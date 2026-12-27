<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Export;

use Gradmesser\Export\CsvExport;
use Gradmesser\Export\ExportFilter;
use Gradmesser\Repository\StoredReading;
use Gradmesser\Translator;
use PHPUnit\Framework\TestCase;

final class CsvExportTest extends TestCase
{
    private static function export(): CsvExport
    {
        return new CsvExport(Translator::fromFile(dirname(__DIR__, 3) . '/resources/lang/de.php'));
    }

    private static function reading(
        string $date,
        ?int $current,
        ?int $min,
        ?int $max,
        ?string $time = null,
        ?string $readOn = null,
        ?string $note = null,
    ): StoredReading {
        return new StoredReading(1, $date, 'app', 1, $current, $min, $max, $time, $readOn, $note);
    }

    /**
     * @return list<string>
     */
    private static function lines(string $csv): array
    {
        self::assertStringStartsWith("\u{FEFF}", $csv);
        self::assertStringEndsWith("\r\n", $csv);

        return explode("\r\n", substr($csv, 3, -2));
    }

    public function testWritesOneLinePerReadingDateWithGermanNumbers(): void
    {
        $csv = self::export()->build([
            self::reading('2026-01-05', 0, -55, 12, '17:00'),
            self::reading('2026-01-10', null, -5, null),
        ], new ExportFilter(2026, 2026, ['current', 'min', 'max']));

        self::assertSame([
            'Stichtag;Uhrzeit;Abgelesen;NT;HT;Abgelesen am;Bemerkung',
            '05.01.2026;17:00;0,0;-5,5;1,2;;',
            '10.01.2026;;;-0,5;;;',
        ], self::lines($csv));
    }

    public function testOnlyChosenFields(): void
    {
        $csv = self::export()->build(
            [self::reading('2026-01-05', 10, -20, 30)],
            new ExportFilter(2026, 2026, ['max']),
        );

        self::assertSame(['Stichtag;Uhrzeit;HT;Abgelesen am;Bemerkung', '05.01.2026;;3,0;;'], self::lines($csv));
    }

    public function testNamesOnlyDifferentReadOnDay(): void
    {
        $csv = self::export()->build([
            self::reading('2026-12-31', 1, 1, 1, readOn: '2027-01-01'),
            self::reading('2026-12-26', 1, 1, 1, readOn: '2026-12-26'),
        ], new ExportFilter(2026, 2026, ['current']));

        $lines = self::lines($csv);
        self::assertSame('31.12.2026;;0,1;01.01.2027;', $lines[1]);
        self::assertSame('26.12.2026;;0,1;;', $lines[2]);
    }

    public function testQuotesSeparatorsAndGuardsFormulas(): void
    {
        $csv = self::export()->build([
            self::reading('2026-01-05', 1, null, null, note: 'Wind; "stark"'),
            self::reading('2026-01-10', 1, null, null, note: '=HYPERLINK("x")'),
            self::reading('2026-01-15', 1, null, null, note: "-1 Grad\nnachts"),
            self::reading('2026-01-20', 1, null, null, note: '@Summe'),
        ], new ExportFilter(2026, 2026, ['current']));

        $body = substr($csv, 3);
        self::assertStringContainsString(';"Wind; ""stark"""' . "\r\n", $body);
        self::assertStringContainsString(';"\'=HYPERLINK(""x"")"' . "\r\n", $body);
        self::assertStringContainsString(";\"'-1 Grad\nnachts\"\r\n", $body);
        self::assertStringContainsString(";'@Summe\r\n", $body);
    }

    public function testEmptyListHasHeaderOnly(): void
    {
        $csv = self::export()->build([], new ExportFilter(2026, 2026, ['current']));

        self::assertSame(['Stichtag;Uhrzeit;Abgelesen;Abgelesen am;Bemerkung'], self::lines($csv));
    }

    public function testFileNameNamesYears(): void
    {
        self::assertSame('Temperaturen_1979-2026.csv', CsvExport::fileName(new ExportFilter(1979, 2026, ['min'])));
    }
}
