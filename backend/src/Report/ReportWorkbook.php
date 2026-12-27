<?php

declare(strict_types=1);

namespace Gradmesser\Report;

use DateTimeImmutable;
use Gradmesser\Calendar\ReadingDate;
use Gradmesser\Statistics\ReadingSeries;
use Gradmesser\Statistics\SlotReading;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Baut die gewohnte Excel-Liste des Ablesers nach (SPEC 9.1). Es gibt keine
 * Vorlagendatei: Aufbau, Schrift, Spaltenbreiten, Farben und Zahlenformate
 * des Originals stehen hier, damit nichts aus der echten Datei ins Git gerät.
 */
final class ReportWorkbook
{
    /** Blattnamen wie im Original; sie sind Daten, keine Bezeichner (CLAUDE.md, Kapitel 2). */
    public const SHEETS = ['Sichtag' => 'current', 'nT' => 'min', 'hT' => 'max'];

    public const FIRST_YEAR = 1979;
    /** Das Original hat leere Spalten bis 2027; erst danach kommt je Jahr eine dazu. */
    public const PREPARED_UNTIL = 2027;
    public const FIRST_YEAR_COLUMN = 3;
    public const FIRST_ROW = 2;
    /** Sechs Blöcke zu zwölf Monaten, getrennt durch eine Leerzeile. */
    public const ROWS_PER_SLOT = 13;

    public const FONT = 'Tahoma';
    public const FONT_SIZE = 12;
    public const VALUE_FORMAT = '0.0_ ;[Red]\-0.0\ ';
    /** „5. Jan.“: Der Schrägstrich ist das Datumstrennzeichen, in deutschem Excel ein Punkt. */
    public const DATE_FORMAT = '[$-407]d/\ mmm/;@';
    public const MEAN_FILL = 'FFF2DBDB';
    /** Ende Februar in Schaltjahren, damit der 29. auffällt. */
    public const LEAP_FILL = 'FFB6DEE8';
    public const LABEL_WIDTH = 11.5546875;
    public const YEAR_WIDTH = 5.88671875;
    public const ZOOM = 90;
    /** Platzhalterjahr der Beschriftung in Spalte A, kein Schaltjahr wie im Original. */
    private const LABEL_YEAR = 2013;

    /**
     * @param ReadingSeries $series nur Ablesungen bis zum Ende des Berichtsmonats
     * @param int $year laufendes Jahr: bis hierher reichen die Mittelwerte
     */
    public function build(ReadingSeries $series, int $year, DateTimeImmutable $now): Spreadsheet
    {
        $book = new Spreadsheet();
        $book->getDefaultStyle()->getFont()->setName(self::FONT)->setSize(self::FONT_SIZE);
        // Keine Dateieigenschaften wie Autor oder Firma (SPEC 9.1).
        $book->getProperties()
            ->setCreator('')
            ->setLastModifiedBy('')
            ->setTitle('')
            ->setCreated($now->getTimestamp())
            ->setModified($now->getTimestamp());
        $book->removeSheetByIndex(0);
        $firstYear = min(self::FIRST_YEAR, self::firstYear($series, $year));
        $lastYear = max(self::PREPARED_UNTIL, $year);
        foreach (self::SHEETS as $title => $field) {
            $sheet = $book->createSheet();
            $sheet->setTitle($title);
            $this->layout($sheet, $firstYear, $lastYear, $year, $title === 'Sichtag');
            foreach ($series->readings as $reading) {
                $this->writeValue($sheet, $reading, $firstYear, $field);
            }
        }
        $book->setActiveSheetIndex(0);

        return $book;
    }

    public static function row(int $month, int $slot): int
    {
        return self::FIRST_ROW + ($slot - 1) * self::ROWS_PER_SLOT + $month - 1;
    }

    public static function lastRow(): int
    {
        return self::row(12, ReadingDate::LAST_SLOT);
    }

    public static function yearColumn(int $year, int $firstYear = self::FIRST_YEAR): string
    {
        return Coordinate::stringFromColumnIndex(self::FIRST_YEAR_COLUMN + $year - $firstYear);
    }

    /** Spalte des rechten Mittelwerts: nach dem letzten Jahr und einer Leerspalte. */
    public static function meanColumn(int $lastYear, int $firstYear = self::FIRST_YEAR): string
    {
        return Coordinate::stringFromColumnIndex(self::FIRST_YEAR_COLUMN + $lastYear - $firstYear + 2);
    }

    private static function firstYear(ReadingSeries $series, int $year): int
    {
        return $series->readings === [] ? $year : $series->readings[0]->year;
    }

    private function layout(Worksheet $sheet, int $firstYear, int $lastYear, int $year, bool $meanInB): void
    {
        $meanColumn = self::meanColumn($lastYear, $firstYear);
        $lastRow = self::lastRow();
        $sheet->getSheetView()->setZoomScale(self::ZOOM);
        $sheet->freezePane('B2');
        $sheet->getColumnDimension('A')->setWidth(self::LABEL_WIDTH);
        $sheet->getStyle("A1:A$lastRow")->getNumberFormat()->setFormatCode(self::DATE_FORMAT);
        $sheet->getStyle("B2:$meanColumn$lastRow")->getNumberFormat()->setFormatCode(self::VALUE_FORMAT);
        $sheet->getStyle("{$meanColumn}1:$meanColumn$lastRow")->getFill()
            ->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB(self::MEAN_FILL);
        $sheet->getColumnDimension($meanColumn)->setWidth(self::YEAR_WIDTH);
        for ($y = $firstYear; $y <= $lastYear; $y++) {
            $column = self::yearColumn($y, $firstYear);
            $sheet->setCellValue($column . '1', $y);
            $sheet->getColumnDimension($column)->setWidth(self::YEAR_WIDTH);
            if (ReadingDate::lastDayOfMonth($y, 2) === 29) {
                $sheet->getStyle($column . self::row(2, ReadingDate::LAST_SLOT))->getFill()
                    ->setFillType(Fill::FILL_SOLID)->getStartColor()->setARGB(self::LEAP_FILL);
            }
        }
        $first = self::yearColumn($firstYear, $firstYear);
        $last = self::yearColumn($year, $firstYear);
        for ($slot = 1; $slot <= ReadingDate::LAST_SLOT; $slot++) {
            for ($month = 1; $month <= 12; $month++) {
                $row = self::row($month, $slot);
                $day = ReadingDate::fromSlot(self::LABEL_YEAR, $month, $slot)->day();
                $sheet->setCellValue(
                    "A$row",
                    ExcelDate::formattedPHPToExcel(self::LABEL_YEAR, $month, $day),
                );
                // Ohne Werte bleibt die Zelle leer statt #DIV/0! (SPEC 9.1).
                $mean = "=IFERROR(AVERAGE($first$row:$last$row),\"\")";
                $sheet->setCellValue($meanColumn . $row, $mean);
                if ($meanInB) {
                    $sheet->setCellValue("B$row", $mean);
                }
            }
        }
    }

    private function writeValue(Worksheet $sheet, SlotReading $reading, int $firstYear, string $field): void
    {
        $tenths = match ($field) {
            'current' => $reading->values->currentTenths,
            'min' => $reading->values->minTenths,
            default => $reading->values->maxTenths,
        };
        if ($tenths === null) {
            return;
        }
        $cell = self::yearColumn($reading->year, $firstYear) . self::row($reading->month, $reading->slot);
        $sheet->setCellValue($cell, $tenths / 10);
    }
}
