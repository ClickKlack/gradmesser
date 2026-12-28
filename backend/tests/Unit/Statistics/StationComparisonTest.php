<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Statistics;

use Gradmesser\Calendar\ReadingDate;
use Gradmesser\Capture\ReadingValues;
use Gradmesser\Statistics\ReadingSeries;
use Gradmesser\Statistics\SlotReading;
use Gradmesser\Statistics\StationComparison;
use Gradmesser\Statistics\StationSeries;
use PHPUnit\Framework\TestCase;

final class StationComparisonTest extends TestCase
{
    /**
     * @param array<string, array{?int, ?int, ?int}> $values Stichtag => Stichtagswert, NT, HT
     */
    private static function own(array $values): ReadingSeries
    {
        $readings = [];
        foreach ($values as $date => [$current, $min, $max]) {
            $readingDate = ReadingDate::fromDate($date);
            $readings[] = new SlotReading(
                $date,
                $readingDate->year,
                $readingDate->month,
                $readingDate->slot,
                new ReadingValues($current, $min, $max),
            );
        }

        return new ReadingSeries($readings);
    }

    /**
     * Station mit HT = $max an jedem Tag der genannten Stichtage, Stichtagswert über Stunden.
     *
     * @param list<ReadingDate> $dates
     * @param array<string, int> $maxByDate Stichtag => HT der Station
     * @param array<string, int> $currentByDate Stichtag => Stundenwert zur Ablesung um 17:00
     */
    private static function station(array $dates, array $maxByDate, array $currentByDate = []): StationSeries
    {
        $daily = [];
        foreach ($maxByDate as $date => $max) {
            $day = new \DateTimeImmutable(StationSeries::periodStart(ReadingDate::fromDate($date)));
            for (; $day->format('Y-m-d') <= $date; $day = $day->modify('+1 day')) {
                $daily[$day->format('Y-m-d')] = ['max' => $max, 'min' => null];
            }
        }
        $moments = [];
        $hourly = [];
        foreach ($currentByDate as $date => $value) {
            $moments[$date] = ['read_on' => $date, 'reading_time' => '17:00'];
        }
        $hours = StationSeries::hours($moments);
        foreach ($currentByDate as $date => $value) {
            $hourly[$hours[$date]] = $value;
        }

        return StationSeries::build('00042', 'Musterstadt-Süd', $dates, $daily, $hours, $hourly);
    }

    public function testRowsCarryBothSeriesAndAnomaly(): void
    {
        $dates = ReadingDate::range(ReadingDate::fromSlot(2025, 12, 6), ReadingDate::fromSlot(2026, 1, 2));
        $own = self::own(['2025-12-31' => [1, 0, 50], '2026-01-05' => [10, -20, 80], '2026-01-10' => [0, 0, 0]]);
        $station = self::station($dates, ['2026-01-05' => 65, '2026-01-10' => 0], ['2026-01-05' => 12]);

        $result = StationComparison::build(2026, $dates, $own, $station);

        self::assertSame(['station_id' => '00042', 'station_name' => 'Musterstadt-Süd'], $result['station']);
        self::assertSame(2026, $result['year']);
        self::assertCount(2, $result['slots']);
        self::assertSame(
            [
                'reading_date' => '2026-01-05',
                'year' => 2026,
                'month' => 1,
                'slot' => 1,
                'previous_missing' => false,
                'current_tenths' => 10,
                'station_current_tenths' => 12,
                'anomaly_current_tenths' => -2,
                'min_tenths' => -20,
                'station_min_tenths' => null,
                'anomaly_min_tenths' => null,
                'max_tenths' => 80,
                'station_max_tenths' => 65,
                'anomaly_max_tenths' => 15,
            ],
            $result['slots'][0],
        );
        // 0 gegen 0 ist ein Vergleich mit Abweichung 0, kein fehlender Wert.
        self::assertSame(0, $result['slots'][1]['anomaly_max_tenths']);
    }

    public function testMissingPreviousReadingIsShownButNotCounted(): void
    {
        $dates = ReadingDate::range(ReadingDate::fromSlot(2026, 3, 1), ReadingDate::fromSlot(2026, 3, 3));
        $own = self::own(['2026-03-05' => [null, null, 100], '2026-03-15' => [null, null, 40]]);
        $station = self::station($dates, ['2026-03-05' => 90, '2026-03-15' => 10]);

        $result = StationComparison::build(2026, $dates, $own, $station);

        self::assertTrue($result['slots'][0]['previous_missing']);
        self::assertTrue($result['slots'][2]['previous_missing']);
        self::assertSame(30, $result['slots'][2]['anomaly_max_tenths']);
        self::assertSame(['mean_tenths' => null, 'median_tenths' => null, 'n' => 0], $result['months'][2]['max']);
        self::assertSame([], $result['largest']['max']);
    }

    public function testMeanAndMedianPerMonthAndYear(): void
    {
        $dates = ReadingDate::range(ReadingDate::fromSlot(2025, 12, 6), ReadingDate::fromSlot(2026, 2, 1));
        $values = [];
        $maxima = [];
        foreach ($dates as $index => $date) {
            $values[$date->toDateString()] = [null, null, 100];
            // Abweichungen 0, 10, 20, … je Stichtag
            $maxima[$date->toDateString()] = 100 - 10 * $index;
        }
        $result = StationComparison::build(2026, $dates, self::own($values), self::station($dates, $maxima));

        self::assertCount(12, $result['months']);
        // Januar: Abweichungen 10 bis 60, der 31.12. davor zählt zum Vorjahr.
        self::assertSame(['mean_tenths' => 35.0, 'median_tenths' => 35.0, 'n' => 6], $result['months'][0]['max']);
        self::assertSame(['mean_tenths' => 70.0, 'median_tenths' => 70.0, 'n' => 1], $result['months'][1]['max']);
        self::assertSame(['mean_tenths' => null, 'median_tenths' => null, 'n' => 0], $result['months'][11]['max']);
        self::assertSame(12, $result['months'][11]['month']);
        self::assertSame(
            [2025, 2026],
            array_column($result['years'], 'year'),
        );
        // Der erste Stichtag hat keinen Vorgänger in der Reihe und zählt nicht.
        self::assertSame(['mean_tenths' => null, 'median_tenths' => null, 'n' => 0], $result['years'][0]['max']);
        self::assertSame(7, $result['years'][1]['max']['n']);
    }

    public function testLargestByAmountWithEarlierFirstOnTies(): void
    {
        $dates = ReadingDate::range(ReadingDate::fromSlot(2025, 1, 1), ReadingDate::fromSlot(2026, 12, 6));
        $values = [];
        $maxima = [];
        foreach ($dates as $index => $date) {
            $values[$date->toDateString()] = [null, null, 0];
            $maxima[$date->toDateString()] = $index % 2 === 0 ? $index : -$index;
        }
        $maxima['2025-01-10'] = 200;
        $maxima['2025-01-15'] = -200;

        $result = StationComparison::build(2025, $dates, self::own($values), self::station($dates, $maxima));
        $largest = $result['largest']['max'];

        self::assertCount(StationComparison::LARGEST, $largest);
        self::assertSame(
            ['reading_date' => '2025-01-10', 'own_tenths' => 0, 'station_tenths' => 200, 'anomaly_tenths' => -200],
            $largest[0],
        );
        self::assertSame('2025-01-15', $largest[1]['reading_date']);
        self::assertSame(200, $largest[1]['anomaly_tenths']);
        self::assertSame(143, abs($largest[2]['anomaly_tenths']));
        self::assertSame([], $result['largest']['current']);
    }
}
