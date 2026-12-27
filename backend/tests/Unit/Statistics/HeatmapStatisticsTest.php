<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Statistics;

use Gradmesser\Statistics\HeatmapStatistics;
use Gradmesser\Statistics\ReadingSeries;
use Gradmesser\Statistics\ReferencePeriod;
use PHPUnit\Framework\TestCase;

/**
 * Erfundene Werte. Referenzzeitraum 1980 bis 1981, heute der 12.03.1982.
 */
final class HeatmapStatisticsTest extends TestCase
{
    /**
     * @return array<string, mixed>
     */
    private static function build(string $today = '1982-03-12'): array
    {
        return HeatmapStatistics::build(new ReadingSeries([
            RecordsTest::reading('1980-01-05', 1, 10, -20, 30),
            RecordsTest::reading('1981-01-05', 1, 30, null, 50),
            RecordsTest::reading('1981-12-31', 6, 0, -40, 20),
            RecordsTest::reading('1982-01-05', 1, -15, -60, 0),
            RecordsTest::reading('1982-02-28', 6, 70, 10, 90),
        ]), new ReferencePeriod(1980, 1981), $today);
    }

    public function testOneRowPerYearFrom1979(): void
    {
        $result = self::build();

        self::assertSame(['start_year' => 1980, 'end_year' => 1981], $result['reference_period']);
        self::assertSame([1979, 1980, 1981, 1982], array_column($result['years'], 'year'));
        self::assertCount(4, $result['current']['values']);
        self::assertCount(72, $result['current']['values'][0]);
        self::assertCount(72, $result['max']['anomalies'][3]);
    }

    public function testDueCountsPastReadingDatesOnly(): void
    {
        $years = self::build()['years'];

        self::assertSame(72, $years[0]['due']);
        // Januar und Februar je sechs, im März der 5. und 10.
        self::assertSame(14, $years[3]['due']);
    }

    public function testDueOnReadingDateItselfAndNewYear(): void
    {
        self::assertSame(15, self::build('1982-03-15')['years'][3]['due']);
        self::assertSame(0, self::build('1982-01-04')['years'][3]['due']);
        self::assertSame(1, self::build('1982-01-05')['years'][3]['due']);
    }

    public function testValuesSitAtTheirSlot(): void
    {
        $values = self::build()['current']['values'];

        self::assertSame(10, $values[1][0]);
        self::assertSame(0, $values[2][71]);
        self::assertSame(70, $values[3][11]);
        self::assertNull($values[3][1]);
        self::assertNull($values[0][0]);
    }

    public function testAnomalyAgainstMeanOfSameSlot(): void
    {
        $result = self::build();

        // Referenz 5. Januar: (10 + 30) / 2 = 20.
        self::assertEquals(-35, $result['current']['anomalies'][3][0]);
        self::assertEquals(-10, $result['current']['anomalies'][1][0]);
        // 0 ist ein Wert, keine Lücke.
        self::assertEquals(0, $result['current']['anomalies'][2][71]);
        // NT 1981 fehlt; Referenz nur aus 1980.
        self::assertEquals(-40, $result['min']['anomalies'][3][0]);
        self::assertNull($result['min']['anomalies'][1][1]);
    }

    public function testNoAnomalyWithoutReference(): void
    {
        $result = self::build();

        // Den 28. Februar gibt es im Referenzzeitraum nicht.
        self::assertSame(70, $result['current']['values'][3][11]);
        self::assertNull($result['current']['anomalies'][3][11]);
    }

    public function testEmptySeries(): void
    {
        $result = HeatmapStatistics::build(new ReadingSeries([]), new ReferencePeriod(1980, 1981), '1979-06-30');

        // Der 30. Juni ist selbst Stichtag: sechs Monate zu je sechs.
        self::assertSame([['year' => 1979, 'due' => 36]], $result['years']);
        self::assertSame(array_fill(0, 72, null), $result['current']['values'][0]);
        self::assertSame(array_fill(0, 72, null), $result['current']['anomalies'][0]);
    }
}
