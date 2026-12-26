<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Import;

use Gradmesser\Import\ImportException;
use Gradmesser\Import\ReadingTimes;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ReadingTimesTest extends TestCase
{
    public function testParsesAndSortsTimes(): void
    {
        $csv = "reading_date,reading_time\n2001-01-10,22:00\n2001-01-05,17:00\n";

        self::assertSame(['2001-01-05' => '17:00', '2001-01-10' => '22:00'], ReadingTimes::parse($csv));
    }

    public function testAcceptsBomWindowsLineEndingsBlankLinesAndSpaces(): void
    {
        $csv = "\u{FEFF}reading_date,reading_time\r\n\r\n 2001-02-28 , 07:05 \r\n";

        self::assertSame(['2001-02-28' => '07:05'], ReadingTimes::parse($csv));
    }

    public function testHeaderOnlyGivesNoTimes(): void
    {
        self::assertSame([], ReadingTimes::parse("reading_date,reading_time\n"));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function wrongHeaders(): iterable
    {
        yield 'leer' => [''];
        yield 'falsche Reihenfolge' => ["reading_time,reading_date\n"];
        yield 'Semikolon' => ["reading_date;reading_time\n"];
    }

    #[DataProvider('wrongHeaders')]
    public function testWrongHeaderIsRejected(string $csv): void
    {
        $this->expectException(ImportException::class);
        $this->expectExceptionMessage('erste Zeile muss „reading_date,reading_time“ lauten');

        ReadingTimes::parse($csv);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidLines(): iterable
    {
        yield 'drei Spalten' => ['2001-01-05,17:00,x', 'zwei Spalten erwartet.'];
        yield 'eine Spalte' => ['2001-01-05', 'zwei Spalten erwartet.'];
        yield 'kein Stichtag' => ['2001-01-06,17:00', 'Kein Stichtag: 2001-01-06.'];
        yield 'kein Datum' => ['05.01.2001,17:00', 'Ungültiges Datum: 05.01.2001.'];
        yield 'Stunde 24' => ['2001-01-05,24:00', 'Uhrzeit „24:00“ ist nicht im Format HH:MM.'];
        yield 'Minute 60' => ['2001-01-05,17:60', 'Uhrzeit „17:60“ ist nicht im Format HH:MM.'];
        yield 'ohne führende Null' => ['2001-01-05,7:00', 'Uhrzeit „7:00“ ist nicht im Format HH:MM.'];
        yield 'mit Sekunden' => ['2001-01-05,17:00:00', 'Uhrzeit „17:00:00“ ist nicht im Format HH:MM.'];
    }

    #[DataProvider('invalidLines')]
    public function testInvalidLinesAreReportedWithLineNumber(string $line, string $problem): void
    {
        try {
            ReadingTimes::parse("reading_date,reading_time\n" . $line . "\n");
            self::fail('ImportException erwartet');
        } catch (ImportException $exception) {
            self::assertSame(['Uhrzeiten, Zeile 2: ' . $problem], $exception->problems);
        }
    }

    public function testDuplicateDateIsReported(): void
    {
        try {
            ReadingTimes::parse("reading_date,reading_time\n2001-01-05,17:00\n2001-01-05,18:00\n");
            self::fail('ImportException erwartet');
        } catch (ImportException $exception) {
            self::assertSame(['Uhrzeiten, Zeile 3: Stichtag 2001-01-05 doppelt.'], $exception->problems);
        }
    }

    public function testAllProblemsAreCollected(): void
    {
        try {
            ReadingTimes::parse("reading_date,reading_time\nx\n2001-01-05,17:00\ny\n");
            self::fail('ImportException erwartet');
        } catch (ImportException $exception) {
            self::assertCount(2, $exception->problems);
            self::assertStringContainsString("Import nicht möglich:\n- Uhrzeiten, Zeile 2", $exception->getMessage());
        }
    }
}
