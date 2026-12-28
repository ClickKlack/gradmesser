<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Statistics;

use Gradmesser\Calendar\ReadingDate;
use Gradmesser\Capture\ReadingValues;
use Gradmesser\Statistics\ReadingSeries;
use Gradmesser\Statistics\SlotReading;
use Gradmesser\Statistics\StationSeries;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class StationSeriesTest extends TestCase
{
    /**
     * Tageswerte für jeden Tag von bis, HT = Tag des Monats, NT = minus Tag des Monats.
     *
     * @return array<string, array{max: ?int, min: ?int}>
     */
    private static function days(string $from, string $to): array
    {
        $days = [];
        for ($day = new \DateTimeImmutable($from); $day->format('Y-m-d') <= $to; $day = $day->modify('+1 day')) {
            $days[$day->format('Y-m-d')] = ['max' => (int) $day->format('j'), 'min' => -(int) $day->format('j')];
        }

        return $days;
    }

    /**
     * @param array<string, array{max: ?int, min: ?int}> $daily
     * @param array<string, string> $hours
     * @param array<string, ?int> $hourly
     */
    private static function series(string $date, array $daily, array $hours = [], array $hourly = []): StationSeries
    {
        $dates = [ReadingDate::fromDate($date)];

        return StationSeries::build('00042', 'Musterstadt-Süd', $dates, $daily, $hours, $hourly);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function periods(): iterable
    {
        yield 'Mitte Dezember' => ['2026-12-20', '2026-12-16', '2026-12-20'];
        yield 'Jahreswechsel' => ['2027-01-05', '2027-01-01', '2027-01-05'];
        yield 'Februar ohne Schalttag' => ['2026-02-28', '2026-02-26', '2026-02-28'];
        yield 'Schaltjahr' => ['2024-02-29', '2024-02-26', '2024-02-29'];
        yield 'Monatsende mit 31 Tagen' => ['2026-01-31', '2026-01-26', '2026-01-31'];
    }

    #[DataProvider('periods')]
    public function testExtremesCoverExactlyThePeriod(string $date, string $first, string $last): void
    {
        $series = self::series($date, self::days($first, $last));

        self::assertSame($first, StationSeries::periodStart(ReadingDate::fromDate($date)));
        self::assertSame((int) substr($last, 8), $series->value($date, 'max'));
        self::assertSame(-(int) substr($last, 8), $series->value($date, 'min'));
    }

    public function testDaysOutsideThePeriodDoNotCount(): void
    {
        $daily = self::days('2026-12-15', '2026-12-21');
        $daily['2026-12-15'] = ['max' => 300, 'min' => -300];
        $daily['2026-12-21'] = ['max' => 300, 'min' => -300];

        $series = self::series('2026-12-20', $daily);

        self::assertSame(20, $series->value('2026-12-20', 'max'));
        self::assertSame(-20, $series->value('2026-12-20', 'min'));
    }

    public function testMissingDayMeansNoComparison(): void
    {
        $daily = self::days('2026-12-16', '2026-12-20');
        unset($daily['2026-12-18']);

        $series = self::series('2026-12-20', $daily);

        self::assertNull($series->value('2026-12-20', 'max'));
        self::assertNull($series->value('2026-12-20', 'min'));
    }

    public function testMissingValueCountsOnlyForItsField(): void
    {
        $daily = self::days('2026-12-16', '2026-12-20');
        $daily['2026-12-17'] = ['max' => null, 'min' => -17];

        $series = self::series('2026-12-20', $daily);

        self::assertNull($series->value('2026-12-20', 'max'));
        self::assertSame(-20, $series->value('2026-12-20', 'min'));
    }

    public function testZeroIsAValue(): void
    {
        $daily = array_map(static fn (): array => ['max' => 0, 'min' => 0], self::days('2026-12-16', '2026-12-20'));

        $series = self::series('2026-12-20', $daily, ['2026-12-20' => '2026-12-20T16:00:00Z'], [
            '2026-12-20T16:00:00Z' => 0,
        ]);

        self::assertSame(0, $series->value('2026-12-20', 'max'));
        self::assertSame(0, $series->value('2026-12-20', 'current'));
    }

    public function testCurrentComesFromTheNearestHour(): void
    {
        $hours = StationSeries::hours([
            '2026-12-20' => ['read_on' => '2026-12-20', 'reading_time' => '17:00'],
            '2026-07-15' => ['read_on' => '2026-07-15', 'reading_time' => '17:00'],
        ]);

        self::assertSame(
            ['2026-12-20' => '2026-12-20T16:00:00Z', '2026-07-15' => '2026-07-15T15:00:00Z'],
            $hours,
        );

        $series = StationSeries::build(
            '00042',
            null,
            [ReadingDate::fromDate('2026-12-20'), ReadingDate::fromDate('2026-07-15')],
            [],
            $hours,
            ['2026-12-20T16:00:00Z' => -15, '2026-12-20T17:00:00Z' => 99, '2026-07-15T15:00:00Z' => 251],
        );

        self::assertSame(-15, $series->value('2026-12-20', 'current'));
        self::assertSame(251, $series->value('2026-07-15', 'current'));
    }

    public function testNoTimeOrNoHourMeansNoCurrent(): void
    {
        $series = StationSeries::build(
            '00042',
            null,
            [ReadingDate::fromDate('2026-12-20'), ReadingDate::fromDate('2026-12-15')],
            [],
            ['2026-12-15' => '2026-12-15T16:00:00Z'],
            ['2026-12-20T16:00:00Z' => 10],
        );

        self::assertNull($series->value('2026-12-20', 'current'));
        self::assertNull($series->value('2026-12-15', 'current'));
        self::assertNull($series->value('2026-12-10', 'current'));
    }

    public function testAnnotateAddsStationFields(): void
    {
        $series = self::series('2026-12-20', self::days('2026-12-16', '2026-12-20'));

        self::assertSame(
            [
                ['reading_date' => '2026-12-20', 'slot' => 4, 'station_current_tenths' => null,
                    'station_min_tenths' => -20, 'station_max_tenths' => 20],
                ['reading_date' => '2026-12-25', 'station_current_tenths' => null, 'station_min_tenths' => null,
                    'station_max_tenths' => null],
            ],
            $series->annotate([['reading_date' => '2026-12-20', 'slot' => 4], ['reading_date' => '2026-12-25']]),
        );
        self::assertSame(['station_id' => '00042', 'station_name' => 'Musterstadt-Süd'], $series->header());
    }

    public function testPairedMeanUsesOnlyDaysWithBothValues(): void
    {
        $dates = array_map(ReadingDate::fromDate(...), ['2026-12-05', '2026-12-10', '2026-12-15', '2026-12-20']);
        $series = StationSeries::build('00042', null, $dates, self::days('2026-12-01', '2026-12-15'), [], []);
        $own = new ReadingSeries([
            new SlotReading('2026-12-05', 2026, 12, 1, new ReadingValues(null, null, 50)),
            new SlotReading('2026-12-10', 2026, 12, 2, new ReadingValues(null, null, null)),
            new SlotReading('2026-12-15', 2026, 12, 3, new ReadingValues(null, null, 70)),
            new SlotReading('2026-12-20', 2026, 12, 4, new ReadingValues(null, null, 80)),
        ]);

        self::assertSame(['mean_tenths' => 10.0, 'n' => 2], $series->pairedMean($own, 'max'));
        self::assertSame(['mean_tenths' => null, 'n' => 0], $series->pairedMean($own, 'current'));
    }
}
