<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Support;

use Gradmesser\Calendar\ReadingDate;
use Gradmesser\Import\WorkbookParser;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Baut eine Excel-Liste im Aufbau des Originals mit erfundenen Werten (SPEC 10.1).
 *
 * Zeile 1: Jahre ab Spalte C. Zeilen 2 bis 78: sechs Blöcke zu zwölf Monaten,
 * dazwischen je eine Leerzeile. Spalte A: Datum mit Platzhalterjahr 2013.
 */
final class WorkbookBuilder
{
    public const PLACEHOLDER_YEAR = 2013;

    public readonly Spreadsheet $workbook;

    /** @var array<int, int> Jahr => Spalte */
    private array $columns = [];

    /**
     * @param list<int> $years
     */
    public function __construct(array $years)
    {
        $this->workbook = new Spreadsheet();
        $this->workbook->removeSheetByIndex(0);
        foreach ([WorkbookParser::SHEET_CURRENT, WorkbookParser::SHEET_MIN, WorkbookParser::SHEET_MAX] as $name) {
            $sheet = $this->workbook->createSheet();
            $sheet->setTitle($name);
            $this->writeLayout($sheet, $years);
        }
        foreach ($years as $index => $year) {
            $this->columns[$year] = 3 + $index;
        }
    }

    public static function row(int $month, int $slot): int
    {
        return 2 + ($slot - 1) * 13 + ($month - 1);
    }

    public static function columnOf(int $index): int
    {
        return 3 + $index;
    }

    /**
     * Setzt die drei Werte eines Stichtags in Grad. null lässt die Zelle leer.
     */
    public function reading(
        string $date,
        int|float|string|null $current,
        int|float|string|null $min,
        int|float|string|null $max,
    ): self {
        $readingDate = ReadingDate::fromDate($date);
        $row = self::row($readingDate->month, $readingDate->slot);
        $column = $this->columns[$readingDate->year];
        $values = [
            WorkbookParser::SHEET_CURRENT => $current,
            WorkbookParser::SHEET_MIN => $min,
            WorkbookParser::SHEET_MAX => $max,
        ];
        foreach ($values as $name => $value) {
            if ($value !== null) {
                $this->sheet($name)->setCellValue([$column, $row], $value);
            }
        }

        return $this;
    }

    public function sheet(string $name): Worksheet
    {
        $sheet = $this->workbook->getSheetByName($name);
        assert($sheet !== null);

        return $sheet;
    }

    /**
     * @param list<int> $years
     */
    private function writeLayout(Worksheet $sheet, array $years): void
    {
        foreach ($years as $index => $year) {
            $sheet->setCellValue([self::columnOf($index), 1], $year);
        }
        for ($slot = 1; $slot <= ReadingDate::LAST_SLOT; $slot++) {
            for ($month = 1; $month <= 12; $month++) {
                $day = ReadingDate::fromSlot(self::PLACEHOLDER_YEAR, $month, $slot)->day();
                $serial = ExcelDate::formattedPHPToExcel(self::PLACEHOLDER_YEAR, $month, $day);
                $sheet->setCellValue([1, self::row($month, $slot)], $serial);
            }
        }
    }
}
