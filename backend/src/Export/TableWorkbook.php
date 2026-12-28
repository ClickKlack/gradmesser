<?php

declare(strict_types=1);

namespace Gradmesser\Export;

use DateTimeImmutable;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Excel-Datei der aktuellen Ansicht (SPEC 8): je Tabelle ein Blatt, darüber Titel
 * der Ansicht und Name der Tabelle. Texte werden immer als Text geschrieben, damit
 * nichts als Formel ausgeführt wird.
 */
final class TableWorkbook
{
    public const FONT = 'Calibri';
    public const FONT_SIZE = 11;
    /** Tabelle beginnt unter Titel, Tabellenname und einer Leerzeile. */
    public const FIRST_TABLE_ROW = 4;
    public const MAX_SHEET_TITLE = 31;
    /** In Blattnamen verbietet Excel diese Zeichen. */
    private const SHEET_FORBIDDEN = ['\\', '/', '?', '*', '[', ']', ':'];

    public function build(TableExport $export, DateTimeImmutable $now): Spreadsheet
    {
        $book = new Spreadsheet();
        $book->getDefaultStyle()->getFont()->setName(self::FONT)->setSize(self::FONT_SIZE);
        // Keine Dateieigenschaften wie Autor oder Firma, wie bei der Monatsliste (SPEC 9.1).
        $book->getProperties()
            ->setCreator('')
            ->setLastModifiedBy('')
            ->setTitle('')
            ->setCreated($now->getTimestamp())
            ->setModified($now->getTimestamp());
        $book->removeSheetByIndex(0);
        $used = [];
        foreach ($export->tables as $table) {
            $sheet = $book->createSheet();
            $sheet->setTitle(self::sheetTitle($table->name, $used));
            self::fill($sheet, $export->title, $table, $export->source);
        }
        $book->setActiveSheetIndex(0);

        return $book;
    }

    /**
     * Gültiger, eindeutiger Blattname: verbotene Zeichen fallen weg, gekürzt auf 31 Zeichen,
     * bei Gleichheit mit Nummer.
     *
     * @param array<string, true> $used schon vergebene Namen, klein geschrieben
     */
    public static function sheetTitle(string $name, array &$used): string
    {
        $clean = trim(str_replace(self::SHEET_FORBIDDEN, '', $name), " '");
        $base = mb_substr($clean === '' ? 'Tabelle' : $clean, 0, self::MAX_SHEET_TITLE);
        $title = $base;
        for ($number = 2; isset($used[mb_strtolower($title)]); $number++) {
            $suffix = ' (' . $number . ')';
            $title = mb_substr($base, 0, self::MAX_SHEET_TITLE - mb_strlen($suffix)) . $suffix;
        }
        $used[mb_strtolower($title)] = true;

        return $title;
    }

    private static function fill(Worksheet $sheet, string $title, ExportTable $table, ?string $source): void
    {
        $sheet->setCellValueExplicit('A1', $title, DataType::TYPE_STRING);
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->setCellValueExplicit('A2', $table->name, DataType::TYPE_STRING);
        $columns = 1;
        foreach ($table->rows as $index => $row) {
            $rowNumber = self::FIRST_TABLE_ROW + $index;
            foreach ($row as $column => $cell) {
                self::write($sheet, Coordinate::stringFromColumnIndex($column + 1) . $rowNumber, $cell);
            }
            $columns = max($columns, count($row));
        }
        $lastColumn = Coordinate::stringFromColumnIndex($columns);
        if ($source !== null) {
            self::writeSource($sheet, self::FIRST_TABLE_ROW + count($table->rows) + 1, $lastColumn, $source);
        }
        if ($table->headerRows > 0) {
            $lastHeader = self::FIRST_TABLE_ROW + $table->headerRows - 1;
            $sheet->getStyle('A' . self::FIRST_TABLE_ROW . ":$lastColumn$lastHeader")->getFont()->setBold(true);
            // Kopfzeilen und erste Spalte bleiben beim Scrollen stehen, wie in der App (SPEC 7.6).
            $sheet->freezePane('B' . ($lastHeader + 1));
        }
        for ($column = 1; $column <= $columns; $column++) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($column))->setAutoSize(true);
        }
    }

    /**
     * Quelle mit einer Leerzeile Abstand, damit sie nicht als Datenzeile gilt. Über die
     * Tabellenbreite verbunden, sonst machte die lange Zeile die erste Spalte breit.
     */
    private static function writeSource(Worksheet $sheet, int $row, string $lastColumn, string $source): void
    {
        $cell = 'A' . $row;
        $sheet->setCellValueExplicit($cell, $source, DataType::TYPE_STRING);
        $sheet->getStyle($cell)->getFont()->setItalic(true);
        if ($lastColumn !== 'A') {
            $sheet->mergeCells($cell . ':' . $lastColumn . $row);
        }
    }

    private static function write(Worksheet $sheet, string $coordinate, string|ExportNumber|null $cell): void
    {
        if ($cell === null || $cell === '') {
            return;
        }
        if (is_string($cell)) {
            $sheet->setCellValueExplicit($coordinate, $cell, DataType::TYPE_STRING);

            return;
        }
        $sheet->setCellValueExplicit($coordinate, $cell->value(), DataType::TYPE_NUMERIC);
        $sheet->getStyle($coordinate)->getNumberFormat()->setFormatCode($cell->format());
    }
}
