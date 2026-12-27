<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Statistics;

use Gradmesser\Statistics\Completeness;
use Gradmesser\Statistics\OverviewStatistics;
use Gradmesser\Statistics\ReadingSeries;
use Gradmesser\Statistics\ReferencePeriod;
use PHPUnit\Framework\TestCase;

/**
 * Erfundene Werte. Referenzzeitraum 1979 bis 1980, heute der 12.03.1982.
 */
final class OverviewStatisticsTest extends TestCase
{
    /**
     * @return array<string, mixed>
     */
    private static function build(): array
    {
        $r = static fn (string $date, int $slot, ?int $current, ?int $min = null)
            => RecordsTest::reading($date, $slot, $current, $min, null);

        return OverviewStatistics::build(new ReadingSeries([
            // Referenz Januar: Slot 1 = 10, Slot 2 = 20, Slot 3 = 30.
            $r('1979-01-05', 1, 0),
            $r('1980-01-05', 1, 20),
            $r('1979-01-10', 2, 20),
            $r('1979-01-15', 3, 30),
            // 1981: Januar mit drei Werten, Februar nur mit zwei.
            $r('1981-01-05', 1, 15, -10),
            $r('1981-01-10', 2, 20, -20),
            $r('1981-01-15', 3, 40, null),
            $r('1981-02-05', 1, 50),
            $r('1981-02-10', 2, 60),
            $r('1981-03-05', 1, 70),
            // 1982 bis heute.
            $r('1982-01-05', 1, -5, -30),
            $r('1982-01-10', 2, 0, -40),
            $r('1982-01-20', 4, 99, -50),
            $r('1982-03-05', 1, 0),
        ]), new ReferencePeriod(1979, 1980), new Completeness(), '1982-03-12');
    }

    public function testOneRowOfTwelveMonthsPerYear(): void
    {
        $result = self::build();

        self::assertSame(['start_year' => 1979, 'end_year' => 1980], $result['reference_period']);
        self::assertSame([1979, 1980, 1981, 1982], $result['years']);
        self::assertCount(4, $result['months']['current']);
        self::assertCount(12, $result['months']['max'][3]);
    }

    public function testMonthAnomalyIsMeanOfSlotAnomalies(): void
    {
        $january = self::build()['months']['current'][2][0];

        // (15 − 10) + (20 − 20) + (40 − 30) = 15, durch 3.
        self::assertSame(3, $january['n']);
        self::assertEquals(5, $january['anomaly_tenths']);
    }

    public function testMonthWithTooFewValuesStaysWhite(): void
    {
        $result = self::build();

        self::assertSame(['anomaly_tenths' => null, 'n' => 2], $result['months']['current'][2][1]);
        self::assertSame(['anomaly_tenths' => null, 'n' => 0], $result['months']['current'][0][5]);
    }

    public function testMonthThatHasNotStartedStaysWhite(): void
    {
        $result = self::build();

        self::assertSame(['anomaly_tenths' => null, 'n' => 0], $result['months']['current'][3][3]);
    }

    public function testMonthWithoutReferenceHasNoAnomaly(): void
    {
        // NT gibt es im Referenzzeitraum nicht.
        $january = self::build()['months']['min'][3][0];

        self::assertSame(3, $january['n']);
        self::assertNull($january['anomaly_tenths']);
    }

    public function testYearToDateComparesOnlySharedReadingDates(): void
    {
        $result = self::build()['year_to_date'];

        self::assertSame(1982, $result['year']);
        self::assertSame(1981, $result['previous_year']);
        // Alle vier Werte 1982: (−5 + 0 + 99 + 0) / 4.
        self::assertSame(4, $result['current']['n']);
        self::assertEquals(23.5, $result['current']['mean_tenths']);
        // Gemeinsam: 5.1., 10.1. und 5.3.; der 20.1. fehlt 1981.
        self::assertSame(3, $result['current']['paired_n']);
        self::assertEqualsWithDelta(-5 / 3, $result['current']['paired_mean_tenths'], 1e-9);
        self::assertEqualsWithDelta(35, $result['current']['previous_mean_tenths'], 1e-9);
        self::assertEqualsWithDelta(-5 / 3 - 35, $result['current']['difference_tenths'], 1e-9);
    }

    public function testYearToDateWithoutSharedValues(): void
    {
        $result = self::build()['year_to_date'];

        // HT gibt es in keinem Jahr.
        self::assertSame(0, $result['max']['n']);
        self::assertNull($result['max']['mean_tenths']);
        self::assertSame(0, $result['max']['paired_n']);
        self::assertNull($result['max']['difference_tenths']);
        // NT 1982 an drei Stichtagen, 1981 gemeinsam nur am 5. und 10. Januar.
        self::assertSame(2, $result['min']['paired_n']);
        self::assertEquals(-20, $result['min']['difference_tenths']);
    }
}
