<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Report;

use DateTimeImmutable;
use Gradmesser\Calendar\ReadingDate;
use Gradmesser\Capture\ReadingValues;
use Gradmesser\Report\ReportColumns;
use Gradmesser\Report\ReportWorkbook;
use Gradmesser\Statistics\ReadingSeries;
use Gradmesser\Translator;
use Gradmesser\Statistics\SlotReading;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PHPUnit\Framework\TestCase;

final class ReportWorkbookTest extends TestCase
{
    /** @var list<Spreadsheet> */
    private array $books = [];

    protected function tearDown(): void
    {
        foreach ($this->books as $book) {
            $book->disconnectWorksheets();
        }
        $this->books = [];
    }

    private static function reading(string $date, ?int $current, ?int $min = null, ?int $max = null): SlotReading
    {
        $day = ReadingDate::fromDate($date);

        return new SlotReading(
            $date,
            $day->year,
            $day->month,
            $day->slot,
            new ReadingValues($current, $min, $max),
        );
    }

    /**
     * @param list<SlotReading> $readings
     * @param array<string, string> $readOn
     */
    private function build(array $readings, int $year = 2026, array $readOn = []): Spreadsheet
    {
        $workbook = new ReportWorkbook(Translator::fromFile(dirname(__DIR__, 3) . '/resources/lang/de.php'));

        return $this->books[] = $workbook->build(
            new ReadingSeries($readings),
            $year,
            new DateTimeImmutable('2027-01-02T08:00:00Z'),
            $readOn,
        );
    }

    private static function sheet(Spreadsheet $book, string $title): Worksheet
    {
        $sheet = $book->getSheetByName($title);
        self::assertNotNull($sheet);

        return $sheet;
    }

    /** Hintergrundfarbe einer Zelle, null ohne Füllung. */
    private static function fill(Spreadsheet $book, string $title, string $cell): ?string
    {
        $fill = self::sheet($book, $title)->getStyle($cell)->getFill();

        return $fill->getFillType() === Fill::FILL_NONE ? null : $fill->getStartColor()->getARGB();
    }

    public function testColumnsLimitYearsAndSheetsForExport(): void
    {
        $workbook = new ReportWorkbook(Translator::fromFile(dirname(__DIR__, 3) . '/resources/lang/de.php'));
        $book = $this->books[] = $workbook->build(
            new ReadingSeries([self::reading('2000-01-05', 12, -37, 5), self::reading('2001-12-31', -5, -9, 41)]),
            2001,
            new DateTimeImmutable('2027-01-02T08:00:00Z'),
            [],
            new ReportColumns(2000, 2001, ['current', 'max']),
        );

        self::assertSame(['Sichtag', 'hT'], $book->getSheetNames());
        $sheet = self::sheet($book, 'Sichtag');
        self::assertSame(2000, $sheet->getCell('C1')->getValue());
        self::assertSame(2001, $sheet->getCell('D1')->getValue());
        self::assertNull($sheet->getCell('E1')->getValue());
        self::assertSame(1.2, $sheet->getCell('C2')->getValue());
        self::assertSame(-0.5, $sheet->getCell('D78')->getValue());
        // Mittel rechts nach einer Leerspalte, über genau die gewählten Jahre.
        self::assertSame('=IFERROR(AVERAGE(C2:D2),"")', $sheet->getCell('F2')->getValue());
        self::assertSame(4.1, self::sheet($book, 'hT')->getCell('D78')->getValue());
    }

    public function testRowsFollowSlotBlocksWithEmptyLines(): void
    {
        self::assertSame(2, ReportWorkbook::row(1, 1));
        self::assertSame(13, ReportWorkbook::row(12, 1));
        self::assertSame(15, ReportWorkbook::row(1, 2));
        self::assertSame(68, ReportWorkbook::row(2, 6));
        self::assertSame(78, ReportWorkbook::lastRow());
        self::assertSame('C', ReportWorkbook::yearColumn(1979));
        self::assertSame('AY', ReportWorkbook::yearColumn(2027));
        self::assertSame('BA', ReportWorkbook::meanColumn(2027));
    }

    public function testWritesValuesToTheirSheetsInDegrees(): void
    {
        $book = $this->build([
            self::reading('1979-01-05', 12, -37, 0),
            self::reading('2026-12-31', -5, null, 41),
        ]);

        self::assertSame(1.2, self::sheet($book, 'Sichtag')->getCell('C2')->getValue());
        self::assertSame(-3.7, self::sheet($book, 'nT')->getCell('C2')->getValue());
        // 0 ist ein Wert, NULL bleibt leer.
        self::assertSame(0, self::sheet($book, 'hT')->getCell('C2')->getValue());
        self::assertSame(-0.5, self::sheet($book, 'Sichtag')->getCell('AX78')->getValue());
        self::assertNull(self::sheet($book, 'nT')->getCell('AX78')->getValue());
        self::assertSame(4.1, self::sheet($book, 'hT')->getCell('AX78')->getValue());
    }

    public function testLeapDayGoesToLastSlotOfFebruary(): void
    {
        $book = $this->build([self::reading('2024-02-29', 33), self::reading('2025-02-28', 22)]);

        $sheet = self::sheet($book, 'Sichtag');
        self::assertSame(3.3, $sheet->getCell('AV68')->getValue());
        self::assertSame(2.2, $sheet->getCell('AW68')->getValue());
        self::assertSame(ReportWorkbook::LEAP_FILL, $sheet->getStyle('AV68')->getFill()->getStartColor()->getARGB());
        self::assertSame(Fill::FILL_SOLID, $sheet->getStyle('AV68')->getFill()->getFillType());
        self::assertSame(Fill::FILL_NONE, $sheet->getStyle('AW68')->getFill()->getFillType());
        self::assertSame(Fill::FILL_NONE, $sheet->getStyle('AV67')->getFill()->getFillType());
    }

    public function testLayoutLikeTheOriginal(): void
    {
        $book = $this->build([]);

        self::assertSame(['Sichtag', 'nT', 'hT'], $book->getSheetNames());
        self::assertSame('Sichtag', $book->getActiveSheet()->getTitle());
        self::assertSame('Tahoma', $book->getDefaultStyle()->getFont()->getName());
        self::assertEquals(12, $book->getDefaultStyle()->getFont()->getSize());
        foreach ($book->getWorksheetIterator() as $sheet) {
            self::assertSame('B2', $sheet->getFreezePane());
            self::assertSame(90, $sheet->getSheetView()->getZoomScale());
            self::assertSame(1979, $sheet->getCell('C1')->getValue());
            self::assertSame(2027, $sheet->getCell('AY1')->getValue());
            self::assertNull($sheet->getCell('AZ1')->getValue());
            self::assertNull($sheet->getCell('A14')->getValue());
            self::assertNull($sheet->getCell('BA14')->getValue());
            self::assertSame(ReportWorkbook::DATE_FORMAT, $sheet->getStyle('A2')->getNumberFormat()->getFormatCode());
            self::assertSame(ReportWorkbook::VALUE_FORMAT, $sheet->getStyle('C2')->getNumberFormat()->getFormatCode());
            self::assertSame(ReportWorkbook::MEAN_FILL, $sheet->getStyle('BA1')->getFill()->getStartColor()->getARGB());
            self::assertEqualsWithDelta(ReportWorkbook::LABEL_WIDTH, $sheet->getColumnDimension('A')->getWidth(), 1e-9);
            self::assertEqualsWithDelta(ReportWorkbook::YEAR_WIDTH, $sheet->getColumnDimension('AY')->getWidth(), 1e-9);
        }
    }

    public function testLabelsAreDaysOfAPlaceholderYear(): void
    {
        $sheet = self::sheet($this->build([]), 'nT');

        // 05.01.2013 und 28.02.2013 als Excel-Datum, wie im Original.
        self::assertEquals(41279, $sheet->getCell('A2')->getValue());
        self::assertEquals(41333, $sheet->getCell('A68')->getValue());
        self::assertEquals(41639, $sheet->getCell('A78')->getValue());
    }

    public function testMeansReachCurrentYearWithoutDivisionError(): void
    {
        $book = $this->build([self::reading('2025-01-05', 10), self::reading('2026-01-05', 21)]);

        $sichtag = self::sheet($book, 'Sichtag');
        self::assertSame('=IFERROR(AVERAGE(C2:AX2),"")', $sichtag->getCell('BA2')->getValue());
        self::assertSame('=IFERROR(AVERAGE(C2:AX2),"")', $sichtag->getCell('B2')->getValue());
        self::assertEqualsWithDelta(1.55, $sichtag->getCell('BA2')->getCalculatedValue(), 1e-9);
        self::assertSame('', $sichtag->getCell('BA3')->getCalculatedValue());
        self::assertNull(self::sheet($book, 'nT')->getCell('B2')->getValue());
        self::assertSame('=IFERROR(AVERAGE(C2:AX2),"")', self::sheet($book, 'hT')->getCell('BA2')->getValue());
    }

    public function testAddsColumnPerYearFrom2028AndMeanMovesAlong(): void
    {
        $book = $this->build([self::reading('2029-03-10', 5)], 2029);

        $sheet = self::sheet($book, 'Sichtag');
        self::assertSame(2029, $sheet->getCell('BA1')->getValue());
        self::assertNull($sheet->getCell('BB1')->getValue());
        self::assertSame('=IFERROR(AVERAGE(C4:BA4),"")', $sheet->getCell('BC4')->getValue());
        self::assertSame(0.5, $sheet->getCell('BA17')->getValue());
        self::assertSame(ReportWorkbook::MEAN_FILL, $sheet->getStyle('BC1')->getFill()->getStartColor()->getARGB());
    }

    public function testEarlierFirstYearShiftsColumns(): void
    {
        $sheet = self::sheet($this->build([self::reading('1978-01-05', 7)]), 'Sichtag');

        self::assertSame(1978, $sheet->getCell('C1')->getValue());
        self::assertSame(0.7, $sheet->getCell('C2')->getValue());
        self::assertSame('=IFERROR(AVERAGE(C2:AY2),"")', $sheet->getCell('BB2')->getValue());
    }

    public function testHasNoAuthorOrCompany(): void
    {
        $properties = $this->build([])->getProperties();

        self::assertSame('', $properties->getCreator());
        self::assertSame('', $properties->getLastModifiedBy());
        self::assertSame('', $properties->getCompany());
        self::assertSame(1798876800, $properties->getCreated());
    }

    public function testCommentsReadOnDayOnAllSheetsWithValue(): void
    {
        $book = $this->build(
            [self::reading('2026-12-31', -5, null, 41), self::reading('2026-12-25', 10, 0, 20)],
            readOn: ['2026-12-31' => '2027-01-01'],
        );

        foreach (['Sichtag', 'hT'] as $title) {
            $comment = self::sheet($book, $title)->getComment('AX78');
            self::assertSame('Abgelesen am 01.01.2027', $comment->getText()->getPlainText(), $title);
            self::assertSame(ReportWorkbook::COMMENT_AUTHOR, $comment->getAuthor());
        }
        // Ohne Wert kein Kommentar, und abgelesen am Stichtag selbst auch nicht.
        self::assertSame([], self::sheet($book, 'nT')->getComments());
        self::assertSame(['AX78'], array_keys(self::sheet($book, 'Sichtag')->getComments()));
        self::assertSame(ReportWorkbook::READ_ON_FILL, self::fill($book, 'hT', 'AX78'));
        self::assertNull(self::fill($book, 'hT', 'AX73'));
    }

    public function testLeapDayKeepsBlueAndGetsComment(): void
    {
        $book = $this->build(
            [self::reading('2024-02-29', 33, -10, 50), self::reading('2028-02-29', 5, null, 9)],
            2028,
            ['2028-02-29' => '2028-03-01'],
        );

        foreach (['Sichtag', 'nT', 'hT'] as $title) {
            $sheet = self::sheet($book, $title);
            self::assertSame('29. Februar', $sheet->getComment('AV68')->getText()->getPlainText(), $title);
            self::assertSame(ReportWorkbook::LEAP_FILL, self::fill($book, $title, 'AV68'));
        }
        // Auch abweichend abgelesen: beide Hinweise, die Farbe des abweichenden Tags geht vor.
        $sichtag = self::sheet($book, 'Sichtag');
        self::assertSame(
            "29. Februar\nAbgelesen am 01.03.2028",
            $sichtag->getComment('AZ68')->getText()->getPlainText(),
        );
        self::assertSame(ReportWorkbook::READ_ON_FILL, self::fill($book, 'Sichtag', 'AZ68'));
        // Ohne Wert bleibt es beim blauen Hintergrund.
        self::assertArrayNotHasKey('AZ68', self::sheet($book, 'nT')->getComments());
        self::assertSame(ReportWorkbook::LEAP_FILL, self::fill($book, 'nT', 'AZ68'));
    }
}
