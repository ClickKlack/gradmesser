<?php

declare(strict_types=1);

namespace Gradmesser\Import;

use DateTimeZone;
use Gradmesser\Calendar\ReadingDate;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Throwable;

/**
 * Liest die Excel-Liste nach SPEC 10.1 und 10.2.
 *
 * Werte werden unverändert übernommen, ohne Plausibilitätsprüfung (SPEC 10.3).
 * Abgelehnt wird nur, was sich nicht eindeutig zuordnen lässt oder außerhalb
 * des speicherbaren Bereichs liegt.
 */
final class WorkbookParser
{
    /** Blattnamen wie im Original; sie sind Daten, keine Bezeichner (CLAUDE.md, Kapitel 2). */
    public const SHEET_CURRENT = 'Sichtag';
    public const SHEET_MIN = 'nT';
    public const SHEET_MAX = 'hT';

    private const FIRST_YEAR_COLUMN = 3;
    private const FIRST_ROW = 2;
    private const LAST_ROW = 78;
    private const MAX_PROBLEMS = 30;
    /** Gültige Excel-Datumswerte: 1 = 01.01.1900 bis 2958465 = 31.12.9999. */
    private const FIRST_EXCEL_DATE = 1;
    private const LAST_EXCEL_DATE = 2958465;

    /** @var list<string> */
    private array $problems = [];

    /**
     * @return list<ImportedReading> nach Datum sortiert
     * @throws ImportException
     */
    public function parse(Spreadsheet $workbook): array
    {
        $this->problems = [];
        $sheets = $this->sheets($workbook);
        if ($sheets === null) {
            throw new ImportException($this->problems);
        }
        [$current, $min, $max] = $sheets;

        $years = $this->years($current);
        $this->checkSameLayout($current, [$min, $max], $years);
        $rows = $this->rowDates($current);

        $readings = [];
        foreach ($rows as $row => [$month, $slot]) {
            foreach ($years as $column => $year) {
                $reading = $this->reading($sheets, $row, $column, ReadingDate::fromSlot($year, $month, $slot));
                if ($reading !== null) {
                    $readings[] = $reading;
                }
            }
        }
        $this->checkSeparatorRows($sheets, array_keys($rows), array_keys($years));

        if ($this->problems !== []) {
            throw new ImportException(array_slice($this->problems, 0, self::MAX_PROBLEMS));
        }
        usort(
            $readings,
            static fn (ImportedReading $a, ImportedReading $b): int => $a->readingDate->compare($b->readingDate)
        );

        return $readings;
    }

    /**
     * @return array{Worksheet, Worksheet, Worksheet}|null
     */
    private function sheets(Spreadsheet $workbook): ?array
    {
        $sheets = [];
        foreach ([self::SHEET_CURRENT, self::SHEET_MIN, self::SHEET_MAX] as $name) {
            $sheet = $workbook->getSheetByName($name);
            if ($sheet === null) {
                $this->problems[] = 'Blatt „' . $name . '“ fehlt.';
                continue;
            }
            $sheets[] = $sheet;
        }

        return count($sheets) === 3 ? [$sheets[0], $sheets[1], $sheets[2]] : null;
    }

    /**
     * Jahre aus Zeile 1 ab Spalte C bis zur ersten leeren Zelle.
     *
     * @return array<int, int> Spaltennummer => Jahr
     */
    private function years(Worksheet $sheet): array
    {
        $years = [];
        for ($column = self::FIRST_YEAR_COLUMN;; $column++) {
            $value = $sheet->getCell([$column, 1])->getValue();
            if ($value === null || $value === '') {
                break;
            }
            $year = self::wholeNumber($value);
            if ($year === null || $year < 1900 || $year > 2100) {
                $this->problems[] = self::cell($sheet, $column, 1) . ': kein Jahr.';
                continue;
            }
            if (in_array($year, $years, true)) {
                $this->problems[] = self::cell($sheet, $column, 1) . ': Jahr ' . $year . ' doppelt.';
                continue;
            }
            $years[$column] = $year;
        }
        if ($years === []) {
            $this->problems[] = self::SHEET_CURRENT . ': Zeile 1 enthält ab Spalte C keine Jahre.';
        }

        return $years;
    }

    /**
     * Monat und Slot je Zeile aus Spalte A. Leere Zeilen trennen die Blöcke.
     *
     * @return array<int, array{int, int}> Zeile => [Monat, Slot]
     */
    private function rowDates(Worksheet $sheet): array
    {
        $rows = [];
        $seen = [];
        for ($row = self::FIRST_ROW; $row <= self::LAST_ROW; $row++) {
            $value = $sheet->getCell([1, $row])->getValue();
            if ($value === null || $value === '') {
                continue;
            }
            $monthAndSlot = self::monthAndSlot($value);
            if ($monthAndSlot === null) {
                $this->problems[] = self::cell($sheet, 1, $row) . ': kein Stichtag.';
                continue;
            }
            $key = implode('/', $monthAndSlot);
            if (isset($seen[$key])) {
                $this->problems[] = self::cell($sheet, 1, $row) . ': Stichtag doppelt (wie Zeile ' . $seen[$key] . ').';
                continue;
            }
            $seen[$key] = $row;
            $rows[$row] = $monthAndSlot;
        }

        return $rows;
    }

    /**
     * Tag und Monat eines Excel-Datums. Das Jahr ist ein Platzhalter und zählt nicht,
     * außer um den Monatsletzten zu erkennen.
     *
     * @return array{int, int}|null
     */
    private static function monthAndSlot(mixed $value): ?array
    {
        if (!is_int($value) && !is_float($value)) {
            return null;
        }
        // Außerhalb des Excel-Bereichs liefert die Umrechnung stillschweigend unsinnige Daten.
        if ($value < self::FIRST_EXCEL_DATE || $value > self::LAST_EXCEL_DATE) {
            return null;
        }
        $date = ExcelDate::excelToDateTimeObject($value, new DateTimeZone('UTC'));
        $month = (int) $date->format('n');
        $slot = ReadingDate::slotForDay((int) $date->format('Y'), $month, (int) $date->format('j'));

        return $slot === null ? null : [$month, $slot];
    }

    /**
     * Jahre und Stichtage müssen auf allen drei Blättern an derselben Stelle stehen,
     * sonst würden Werte dem falschen Tag zugeordnet.
     *
     * @param list<Worksheet> $others
     * @param array<int, int> $years
     */
    private function checkSameLayout(Worksheet $reference, array $others, array $years): void
    {
        foreach ($others as $sheet) {
            foreach ($years as $column => $year) {
                if (self::wholeNumber($sheet->getCell([$column, 1])->getValue()) !== $year) {
                    $this->problems[] = self::cell($sheet, $column, 1) . ': Jahr weicht von '
                        . self::SHEET_CURRENT . ' ab.';
                }
            }
            for ($row = self::FIRST_ROW; $row <= self::LAST_ROW; $row++) {
                $expected = $reference->getCell([1, $row])->getValue();
                $actual = $sheet->getCell([1, $row])->getValue();
                if (self::monthAndSlotOrEmpty($expected) !== self::monthAndSlotOrEmpty($actual)) {
                    $this->problems[] = self::cell($sheet, 1, $row) . ': Stichtag weicht von '
                        . self::SHEET_CURRENT . ' ab.';
                }
            }
        }
    }

    /**
     * @return array{int, int}|string|null
     */
    private static function monthAndSlotOrEmpty(mixed $value): array|string|null
    {
        return $value === null || $value === '' ? 'leer' : self::monthAndSlot($value);
    }

    /**
     * @param array{Worksheet, Worksheet, Worksheet} $sheets
     */
    private function reading(array $sheets, int $row, int $column, ReadingDate $date): ?ImportedReading
    {
        $values = [];
        foreach ($sheets as $sheet) {
            $values[] = $this->value($sheet, $column, $row);
        }
        $reading = new ImportedReading($date, $values[0], $values[1], $values[2]);

        return $reading->valueCount() === 0 ? null : $reading;
    }

    private function value(Worksheet $sheet, int $column, int $row): ?int
    {
        $cell = $sheet->getCell([$column, $row]);
        try {
            // Formeln zählen mit ihrem Ergebnis (SPEC 10.3).
            $value = $cell->getCalculatedValue();
        } catch (Throwable) {
            $this->problems[] = self::cell($sheet, $column, $row) . ': Formel lässt sich nicht berechnen.';

            return null;
        }
        if ($value === null || $value === '') {
            return null;
        }
        if (!is_int($value) && !is_float($value)) {
            $this->problems[] = self::cell($sheet, $column, $row) . ': keine Zahl.';

            return null;
        }
        $tenths = Tenths::fromDegrees($value);
        if (!Tenths::isInRange($tenths)) {
            $this->problems[] = self::cell($sheet, $column, $row) . ': außerhalb von −40 bis +60 °C.';

            return null;
        }

        return $tenths;
    }

    /**
     * Werte in Zeilen ohne Stichtag würden sonst stillschweigend fehlen.
     *
     * @param array{Worksheet, Worksheet, Worksheet} $sheets
     * @param list<int> $dateRows
     * @param list<int> $yearColumns
     */
    private function checkSeparatorRows(array $sheets, array $dateRows, array $yearColumns): void
    {
        for ($row = self::FIRST_ROW; $row <= self::LAST_ROW; $row++) {
            if (in_array($row, $dateRows, true)) {
                continue;
            }
            foreach ($sheets as $sheet) {
                foreach ($yearColumns as $column) {
                    $value = $sheet->getCell([$column, $row])->getValue();
                    if ($value !== null && $value !== '') {
                        $this->problems[] = self::cell($sheet, $column, $row) . ': Wert in einer Zeile ohne Stichtag.';
                    }
                }
            }
        }
    }

    private static function wholeNumber(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_float($value) && floor($value) === $value) {
            return (int) $value;
        }

        return null;
    }

    private static function cell(Worksheet $sheet, int $column, int $row): string
    {
        return $sheet->getTitle() . '!' . Coordinate::stringFromColumnIndex($column) . $row;
    }
}
