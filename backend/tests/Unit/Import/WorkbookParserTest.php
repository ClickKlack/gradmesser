<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Import;

use Gradmesser\Import\ImportedReading;
use Gradmesser\Import\ImportException;
use Gradmesser\Import\WorkbookParser;
use Gradmesser\Tests\Support\WorkbookBuilder;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PHPUnit\Framework\TestCase;

final class WorkbookParserTest extends TestCase
{
    public function testReadsAllThreeSheetsIntoReadings(): void
    {
        $builder = (new WorkbookBuilder([2001, 2002]))
            ->reading('2001-01-05', 3.5, -1.2, 7)
            ->reading('2002-12-31', -3.7, -9.9, 0.4);

        $readings = (new WorkbookParser())->parse($builder->workbook);

        self::assertSame(
            [['2001-01-05', 35, -12, 70], ['2002-12-31', -37, -99, 4]],
            self::rows($readings)
        );
        self::assertNull($readings[0]->readingTime);
    }

    public function testResultIsSortedByDateAcrossYearsAndBlocks(): void
    {
        $builder = (new WorkbookBuilder([2001, 2002]))
            ->reading('2002-01-05', 1, null, null)
            ->reading('2001-12-31', 2, null, null)
            ->reading('2001-01-10', 3, null, null)
            ->reading('2001-01-05', 4, null, null);

        $dates = array_map(
            static fn (ImportedReading $reading): string => $reading->date(),
            (new WorkbookParser())->parse($builder->workbook)
        );

        self::assertSame(['2001-01-05', '2001-01-10', '2001-12-31', '2002-01-05'], $dates);
    }

    public function testEmptyCellIsNullAndZeroStaysZero(): void
    {
        $builder = (new WorkbookBuilder([2001]))->reading('2001-03-15', 0, null, -0.0);

        self::assertSame([['2001-03-15', 0, null, 0]], self::rows((new WorkbookParser())->parse($builder->workbook)));
    }

    public function testEmptyStringCountsAsEmpty(): void
    {
        $builder = (new WorkbookBuilder([2001]))->reading('2001-03-15', '', 1, null);

        $readings = (new WorkbookParser())->parse($builder->workbook);

        self::assertSame([['2001-03-15', null, 10, null]], self::rows($readings));
    }

    public function testRowsWithoutAnyValueCreateNoReading(): void
    {
        $builder = (new WorkbookBuilder([2001, 2002]))->reading('2001-03-15', 1, 1, 1);

        self::assertCount(1, (new WorkbookParser())->parse($builder->workbook));
    }

    public function testValuesAreRoundedNotTruncated(): void
    {
        $builder = (new WorkbookBuilder([2001]))
            ->reading('2001-01-05', 2.3, 2.29999999, -0.05)
            ->reading('2001-01-10', 0.05, -21.45, 59.96);

        self::assertSame(
            [['2001-01-05', 23, 23, -1], ['2001-01-10', 1, -215, 600]],
            self::rows((new WorkbookParser())->parse($builder->workbook))
        );
    }

    public function testFormulaResultIsImported(): void
    {
        $builder = (new WorkbookBuilder([2001]))->reading('2001-01-05', -3, null, null);
        $builder->sheet(WorkbookParser::SHEET_CURRENT)->setCellValue([3, WorkbookBuilder::row(12, 3)], '=-C2-3');

        $readings = (new WorkbookParser())->parse($builder->workbook);

        self::assertSame(['2001-12-15', 0, null, null], self::rows($readings)[1]);
    }

    public function testCurrentOutsideMinAndMaxIsImportedUnchanged(): void
    {
        $builder = (new WorkbookBuilder([2001]))->reading('2001-06-25', 19, 6, 12);

        self::assertSame([['2001-06-25', 190, 60, 120]], self::rows((new WorkbookParser())->parse($builder->workbook)));
    }

    public function testLastSlotOfFebruaryUsesLeapDay(): void
    {
        $builder = (new WorkbookBuilder([2000, 2001, 2004]))
            ->reading('2000-02-29', 1, null, null)
            ->reading('2001-02-28', 2, null, null)
            ->reading('2004-02-29', 3, null, null);

        $dates = array_column(self::rows((new WorkbookParser())->parse($builder->workbook)), 0);

        self::assertSame(['2000-02-29', '2001-02-28', '2004-02-29'], $dates);
    }

    public function testYearsEndAtFirstEmptyHeaderCell(): void
    {
        $builder = new WorkbookBuilder([2001]);
        $builder->sheet(WorkbookParser::SHEET_CURRENT)->setCellValue([5, 1], 2003);

        self::assertSame([], (new WorkbookParser())->parse($builder->workbook));
    }

    public function testYearAsWholeFloatIsAccepted(): void
    {
        $builder = (new WorkbookBuilder([2001]))->reading('2001-01-05', 1, 1, 1);
        foreach ([WorkbookParser::SHEET_CURRENT, WorkbookParser::SHEET_MIN, WorkbookParser::SHEET_MAX] as $name) {
            $builder->sheet($name)->setCellValue([3, 1], 2001.0);
        }

        self::assertCount(1, (new WorkbookParser())->parse($builder->workbook));
    }

    public function testMissingSheetsAreNamed(): void
    {
        $workbook = new Spreadsheet();
        $workbook->getActiveSheet()->setTitle(WorkbookParser::SHEET_MIN);

        $problems = $this->problems($workbook);

        self::assertSame(['Blatt „Sichtag“ fehlt.', 'Blatt „hT“ fehlt.'], $problems);
    }

    public function testInvalidAndDuplicateYearsAreReported(): void
    {
        $builder = new WorkbookBuilder([2001, 2002, 2003]);
        $current = $builder->sheet(WorkbookParser::SHEET_CURRENT);
        $current->setCellValue([3, 1], 'Jahr');
        $current->setCellValue([4, 1], 2003);
        $current->setCellValue([5, 1], 2003.5);

        $problems = $this->problems($builder->workbook);

        self::assertContains('Sichtag!C1: kein Jahr.', $problems);
        self::assertContains('Sichtag!E1: kein Jahr.', $problems);
        self::assertContains('nT!D1: Jahr weicht von Sichtag ab.', $problems);
    }

    public function testDuplicateYearIsReported(): void
    {
        $builder = new WorkbookBuilder([2001, 2002]);
        foreach ([WorkbookParser::SHEET_CURRENT, WorkbookParser::SHEET_MIN, WorkbookParser::SHEET_MAX] as $name) {
            $builder->sheet($name)->setCellValue([4, 1], 2001);
        }

        self::assertSame(['Sichtag!D1: Jahr 2001 doppelt.'], $this->problems($builder->workbook));
    }

    public function testYearOutOfRangeIsReported(): void
    {
        $builder = new WorkbookBuilder([1899]);

        self::assertContains('Sichtag!C1: kein Jahr.', $this->problems($builder->workbook));
    }

    public function testNoYearsIsReported(): void
    {
        $builder = new WorkbookBuilder([]);

        self::assertSame(['Sichtag: Zeile 1 enthält ab Spalte C keine Jahre.'], $this->problems($builder->workbook));
    }

    public function testDifferentYearOnOtherSheetIsReported(): void
    {
        $builder = new WorkbookBuilder([2001]);
        $builder->sheet(WorkbookParser::SHEET_MAX)->setCellValue([3, 1], 2002);

        self::assertSame(['hT!C1: Jahr weicht von Sichtag ab.'], $this->problems($builder->workbook));
    }

    public function testDifferentDateOnOtherSheetIsReported(): void
    {
        $builder = new WorkbookBuilder([2001]);
        $builder->sheet(WorkbookParser::SHEET_MIN)->setCellValue([1, 2], null);

        self::assertSame(['nT!A2: Stichtag weicht von Sichtag ab.'], $this->problems($builder->workbook));
    }

    public function testCellInColumnAThatIsNoReadingDateIsReported(): void
    {
        $builder = new WorkbookBuilder([2001]);
        foreach ([WorkbookParser::SHEET_CURRENT, WorkbookParser::SHEET_MIN, WorkbookParser::SHEET_MAX] as $name) {
            $builder->sheet($name)->setCellValue([1, 2], 41280); // 6. Januar 2013
            $builder->sheet($name)->setCellValue([1, 3], 'Februar');
        }

        $problems = $this->problems($builder->workbook);

        self::assertSame(['Sichtag!A2: kein Stichtag.', 'Sichtag!A3: kein Stichtag.'], $problems);
    }

    public function testDateOutsideExcelRangeIsReported(): void
    {
        $builder = new WorkbookBuilder([2001]);
        foreach ([WorkbookParser::SHEET_CURRENT, WorkbookParser::SHEET_MIN, WorkbookParser::SHEET_MAX] as $name) {
            $builder->sheet($name)->setCellValue([1, 2], 0);
            $builder->sheet($name)->setCellValue([1, 3], 2958466);
        }

        self::assertSame(
            ['Sichtag!A2: kein Stichtag.', 'Sichtag!A3: kein Stichtag.'],
            $this->problems($builder->workbook)
        );
    }

    public function testDuplicateReadingDateIsReported(): void
    {
        $builder = new WorkbookBuilder([2001]);
        foreach ([WorkbookParser::SHEET_CURRENT, WorkbookParser::SHEET_MIN, WorkbookParser::SHEET_MAX] as $name) {
            $sheet = $builder->sheet($name);
            $sheet->setCellValue([1, 3], $sheet->getCell([1, 2])->getValue());
        }

        self::assertSame(['Sichtag!A3: Stichtag doppelt (wie Zeile 2).'], $this->problems($builder->workbook));
    }

    public function testTextValueIsReported(): void
    {
        $builder = (new WorkbookBuilder([2001]))->reading('2001-01-05', '3,5', null, null);

        self::assertSame(['Sichtag!C2: keine Zahl.'], $this->problems($builder->workbook));
    }

    public function testValueOutsideStorableRangeIsReported(): void
    {
        $builder = (new WorkbookBuilder([2001]))->reading('2001-01-05', null, -40.1, 60.1);

        self::assertSame(
            ['nT!C2: außerhalb von −40 bis +60 °C.', 'hT!C2: außerhalb von −40 bis +60 °C.'],
            $this->problems($builder->workbook)
        );
    }

    public function testBrokenFormulaIsReported(): void
    {
        $builder = new WorkbookBuilder([2001]);
        $builder->sheet(WorkbookParser::SHEET_CURRENT)->setCellValue([3, 2], '=SUMME(');

        self::assertSame(['Sichtag!C2: Formel lässt sich nicht berechnen.'], $this->problems($builder->workbook));
    }

    public function testValueInSeparatorRowIsReported(): void
    {
        $builder = new WorkbookBuilder([2001]);
        $builder->sheet(WorkbookParser::SHEET_MAX)->setCellValue([3, 14], 5);

        self::assertSame(['hT!C14: Wert in einer Zeile ohne Stichtag.'], $this->problems($builder->workbook));
    }

    public function testListOfProblemsIsLimited(): void
    {
        $builder = new WorkbookBuilder([2001]);
        for ($row = 2; $row <= 13; $row++) {
            foreach ([WorkbookParser::SHEET_CURRENT, WorkbookParser::SHEET_MIN, WorkbookParser::SHEET_MAX] as $name) {
                $builder->sheet($name)->setCellValue([3, $row], 'x');
            }
        }

        self::assertCount(30, $this->problems($builder->workbook));
    }

    /**
     * @return list<string>
     */
    private function problems(Spreadsheet $workbook): array
    {
        try {
            (new WorkbookParser())->parse($workbook);
        } catch (ImportException $exception) {
            return $exception->problems;
        }
        self::fail('ImportException erwartet');
    }

    /**
     * @param list<ImportedReading> $readings
     * @return list<array{string, ?int, ?int, ?int}>
     */
    private static function rows(array $readings): array
    {
        return array_map(
            static fn (ImportedReading $reading): array => [
                $reading->date(),
                $reading->currentTenths,
                $reading->minTenths,
                $reading->maxTenths,
            ],
            $readings
        );
    }
}
