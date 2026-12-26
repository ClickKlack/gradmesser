<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Statistics;

use Gradmesser\Capture\ReadingValues;
use Gradmesser\Statistics\Anomaly;
use Gradmesser\Statistics\Completeness;
use Gradmesser\Statistics\MonthStatistics;
use Gradmesser\Statistics\ReadingSeries;
use Gradmesser\Statistics\ReferencePeriod;
use Gradmesser\Statistics\SlotReading;
use Gradmesser\Statistics\YearStatistics;
use PHPUnit\Framework\TestCase;

/**
 * Erfundene Reihe mit Referenzzeitraum 2000 bis 2001; 2000 ist ein Schaltjahr.
 */
final class MonthYearStatisticsTest extends TestCase
{
    private static function series(): ReadingSeries
    {
        $reading = static fn (string $date, int $slot, ?int $current, ?int $min, ?int $max): SlotReading =>
            new SlotReading(
                $date,
                (int) substr($date, 0, 4),
                (int) substr($date, 5, 2),
                $slot,
                new ReadingValues($current, $min, $max),
            );

        return new ReadingSeries([
            $reading('2000-02-05', 1, 10, -10, 20),
            $reading('2000-02-29', 6, -20, -40, 0),
            $reading('2001-02-05', 1, 30, 10, null),
            $reading('2025-02-05', 1, 40, 0, 60),
            $reading('2026-02-05', 1, 0, null, 50),
            $reading('2026-02-10', 2, -10, -30, 10),
            $reading('2026-02-28', 6, 20, 0, 40),
            $reading('2026-03-05', 1, 99, -30, 99),
        ]);
    }

    private static function period(): ReferencePeriod
    {
        return new ReferencePeriod(2000, 2001);
    }

    public function testMonthListsSixReadingDatesWithPreviousYearAndUsualValue(): void
    {
        $month = MonthStatistics::build(2026, 2, self::series(), self::period(), new Completeness(), '2026-12-26');
        $slots = $month['slots'];

        self::assertFalse($month['running']);
        self::assertSame(['start_year' => 2000, 'end_year' => 2001], $month['reference_period']);
        self::assertCount(6, $slots);
        self::assertSame('2026-02-05', $slots[0]['reading_date']);
        self::assertSame(0, $slots[0]['current_tenths']);
        self::assertNull($slots[0]['min_tenths']);
        self::assertSame(40, $slots[0]['previous_current_tenths']);
        self::assertSame(20.0, $slots[0]['reference_current_tenths']);
        self::assertNull($slots[2]['current_tenths']);
        self::assertNull($slots[2]['reference_current_tenths']);
        // Der Monatsletzte vergleicht mit dem 29. Februar des Schaltjahrs.
        self::assertSame('2026-02-28', $slots[5]['reading_date']);
        self::assertSame(-20.0, $slots[5]['reference_current_tenths']);
        self::assertNull($slots[5]['previous_current_tenths']);
    }

    public function testMonthSummaryWithAnomalyFromSlotMeans(): void
    {
        $summary = MonthStatistics::build(2026, 2, self::series(), self::period(), new Completeness(), '2026-12-26')
            ['summary'];

        self::assertSame(3, $summary['current']['n']);
        self::assertEqualsWithDelta(10 / 3, $summary['current']['mean_tenths'], 1e-9);
        self::assertSame(0.0, $summary['current']['median_tenths']);
        self::assertSame(-10, $summary['current']['min_tenths']);
        self::assertTrue($summary['current']['reliable']);
        // −20 am 5., kein Vergleich am 10., +40 am Monatsletzten.
        self::assertSame(10.0, $summary['current']['anomaly_tenths']);
        self::assertSame(1, $summary['current']['previous_year']['n']);
        self::assertSame(3, $summary['current']['reference']['n']);
        self::assertSame(2, $summary['min']['n']);
        self::assertFalse($summary['min']['reliable']);
        self::assertSame(40.0, $summary['min']['anomaly_tenths']);
    }

    public function testMonthRunsUntilItsLastReadingDate(): void
    {
        $series = self::series();

        self::assertTrue(MonthStatistics::build(2026, 2, $series, self::period(), new Completeness(), '2026-02-28')
            ['running']);
        self::assertFalse(MonthStatistics::build(2026, 2, $series, self::period(), new Completeness(), '2026-03-01')
            ['running']);
    }

    public function testEmptyMonthHasNoFigures(): void
    {
        $summary = MonthStatistics::build(1990, 7, self::series(), self::period(), new Completeness(), '2026-12-26')
            ['summary']['max'];

        self::assertSame(0, $summary['n']);
        self::assertNull($summary['mean_tenths']);
        self::assertNull($summary['anomaly_tenths']);
        self::assertFalse($summary['reliable']);
    }

    public function testYearHas72ReadingDatesWithBandOfReferencePeriod(): void
    {
        $year = YearStatistics::build(2026, self::series(), self::period(), new Completeness(), '2026-02-10');
        $slots = $year['slots'];

        self::assertTrue($year['running']);
        self::assertCount(72, $slots);
        self::assertSame(['reading_date' => '2026-02-05', 'month' => 2, 'slot' => 1], array_slice($slots[6], 0, 3));
        self::assertSame(0, $slots[6]['current_tenths']);
        self::assertSame(['p10' => 12.0, 'median' => 20.0, 'p90' => 28.0], $slots[6]['band_current']);
        self::assertSame(['p10' => 20.0, 'median' => 20.0, 'p90' => 20.0], $slots[6]['band_max']);
        self::assertNull($slots[7]['band_current']);
        self::assertSame('2026-02-28', $slots[11]['reading_date']);
        self::assertSame(-20.0, $slots[11]['band_current']['median'] ?? null);
        self::assertSame('2026-12-31', $slots[71]['reading_date']);
        self::assertNull($slots[71]['current_tenths']);
    }

    public function testYearMonthTable(): void
    {
        $months = YearStatistics::build(2026, self::series(), self::period(), new Completeness(), '2026-12-26')
            ['months'];

        self::assertCount(12, $months);
        self::assertSame(2, $months[1]['month']);
        self::assertSame(3, $months[1]['current']['n']);
        self::assertTrue($months[1]['current']['reliable']);
        self::assertEqualsWithDelta(20 / 3, $months[1]['current']['reference_mean_tenths'], 1e-9);
        self::assertSame(1, $months[2]['current']['n']);
        self::assertFalse($months[2]['current']['reliable']);
        self::assertNull($months[2]['current']['reference_mean_tenths']);
        self::assertSame(0, $months[0]['max']['n']);
    }

    public function testYearSummaryWithExtremesAndCompleteness(): void
    {
        $year = YearStatistics::build(2026, self::series(), self::period(), new Completeness(3), '2027-01-01');
        $current = $year['summary']['current'];
        $min = $year['summary']['min'];

        self::assertFalse($year['running']);
        self::assertSame(4, $current['n']);
        self::assertTrue($current['reliable']);
        self::assertSame(10.0, $current['anomaly_tenths']);
        self::assertSame(40.0, $current['previous_year_mean_tenths']);
        self::assertSame(['2026-03-05'], $current['warmest_dates']);
        self::assertSame(['2026-02-10'], $current['coldest_dates']);
        self::assertSame(['2026-02-10', '2026-03-05'], $min['coldest_dates']);
        self::assertFalse(
            YearStatistics::build(2026, self::series(), self::period(), new Completeness(), '2027-01-01')
                ['summary']['current']['reliable'],
        );
    }

    public function testEmptyYear(): void
    {
        $summary = YearStatistics::build(1990, self::series(), self::period(), new Completeness(), '2026-12-26')
            ['summary']['current'];

        self::assertSame(0, $summary['n']);
        self::assertSame([], $summary['warmest_dates']);
        self::assertNull($summary['anomaly_tenths']);
        self::assertNull($summary['previous_year_mean_tenths']);
    }

    public function testAnomalyWithoutReference(): void
    {
        $anomaly = Anomaly::from(self::series(), new ReferencePeriod(1980, 1981));

        self::assertNull($anomaly->referenceMean('current', 2, 1));
        self::assertNull($anomaly->meanAnomaly(self::series(), 'current'));
    }
}
