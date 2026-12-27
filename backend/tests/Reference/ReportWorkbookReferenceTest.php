<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Reference;

use DateTimeImmutable;
use Gradmesser\Import\WorkbookLoader;
use Gradmesser\Report\ReportWorkbook;
use Gradmesser\Translator;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PHPUnit\Framework\TestCase;

/**
 * SPEC 13.5: Die erzeugte Liste enthält für alle importierten Stichtage dieselben
 * Werte wie das Original und denselben Aufbau. Die Originaldatei liegt nur in
 * local/; fehlt sie, wird der Test übersprungen. Hier stehen keine Werte.
 */
final class ReportWorkbookReferenceTest extends TestCase
{
    /** Das Jahr der Datei; bis hierher reichen ihre Werte. */
    private const YEAR = 2026;

    private static ?Spreadsheet $original = null;
    private static ?Spreadsheet $generated = null;

    /** Beide Mappen sind groß; frei geben, damit die übrigen Tests genug Speicher haben. */
    public static function tearDownAfterClass(): void
    {
        self::$original?->disconnectWorksheets();
        self::$generated?->disconnectWorksheets();
        self::$original = null;
        self::$generated = null;
    }

    private static function original(): Spreadsheet
    {
        ReferenceData::requireFiles();

        return self::$original ??= WorkbookLoader::load(ReferenceData::root() . '/local/Temperaturen.xlsx');
    }

    private static function generated(): Spreadsheet
    {
        $workbook = new ReportWorkbook(Translator::fromFile(dirname(__DIR__, 2) . '/resources/lang/de.php'));

        return self::$generated ??= $workbook->build(
            ReferenceData::series(),
            self::YEAR,
            new DateTimeImmutable('2026-12-26T12:00:00Z'),
        );
    }

    public function testSheetsAndOrderMatchWithoutEmptyExtraSheets(): void
    {
        self::assertSame(['Sichtag', 'nT', 'hT'], array_slice(self::original()->getSheetNames(), 0, 3));
        self::assertSame(['Sichtag', 'nT', 'hT'], self::generated()->getSheetNames());
    }

    public function testSameYearsAndRowLabels(): void
    {
        foreach (array_keys(ReportWorkbook::SHEETS) as $title) {
            $original = self::sheet(self::original(), $title);
            $generated = self::sheet(self::generated(), $title);
            for ($column = 1; $column <= Coordinate::columnIndexFromString('AY'); $column++) {
                self::assertSame(
                    self::number($original->getCell([$column, 1])->getValue()),
                    self::number($generated->getCell([$column, 1])->getValue()),
                    "$title, Spalte $column, Zeile 1",
                );
            }
            for ($row = 1; $row <= ReportWorkbook::lastRow(); $row++) {
                self::assertSame(
                    self::number($original->getCell([1, $row])->getValue()),
                    self::number($generated->getCell([1, $row])->getValue()),
                    "$title, A$row",
                );
                self::assertSame(
                    $original->getStyle("A$row")->getNumberFormat()->getFormatCode(),
                    $generated->getStyle("A$row")->getNumberFormat()->getFormatCode(),
                );
            }
        }
    }

    public function testSameValuesForAllReadings(): void
    {
        $compared = 0;
        foreach (array_keys(ReportWorkbook::SHEETS) as $title) {
            $original = self::sheet(self::original(), $title);
            $generated = self::sheet(self::generated(), $title);
            $lastColumn = Coordinate::columnIndexFromString(ReportWorkbook::yearColumn(self::YEAR));
            for ($row = ReportWorkbook::FIRST_ROW; $row <= ReportWorkbook::lastRow(); $row++) {
                for ($column = ReportWorkbook::FIRST_YEAR_COLUMN; $column <= $lastColumn; $column++) {
                    $expected = self::number($original->getCell([$column, $row])->getCalculatedValue());
                    $actual = self::number($generated->getCell([$column, $row])->getValue());
                    self::assertSame(
                        $expected === null ? null : round($expected, 1),
                        $actual,
                        $title . ' ' . Coordinate::stringFromColumnIndex($column) . $row,
                    );
                    $compared += $expected === null ? 0 : 1;
                }
            }
        }

        self::assertGreaterThan(0, $compared);
    }

    public function testMeansReachCurrentYearAndAgreeOnSichtag(): void
    {
        $last = ReportWorkbook::yearColumn(self::YEAR);
        foreach (array_keys(ReportWorkbook::SHEETS) as $title) {
            $sheet = self::sheet(self::generated(), $title);
            for ($month = 1; $month <= 12; $month++) {
                for ($slot = 1; $slot <= 6; $slot++) {
                    $row = ReportWorkbook::row($month, $slot);
                    self::assertSame(
                        "=IFERROR(AVERAGE(C$row:$last$row),\"\")",
                        $sheet->getCell("BA$row")->getValue(),
                        "$title BA$row",
                    );
                    if ($title === 'Sichtag') {
                        self::assertSame(
                            $sheet->getCell("BA$row")->getCalculatedValue(),
                            $sheet->getCell("B$row")->getCalculatedValue(),
                        );
                    }
                }
            }
        }
    }

    private static function sheet(Spreadsheet $book, string $title): Worksheet
    {
        $sheet = $book->getSheetByName($title);
        self::assertNotNull($sheet, $title);

        return $sheet;
    }

    private static function number(mixed $value): ?float
    {
        return is_int($value) || is_float($value) ? (float) $value : null;
    }
}
