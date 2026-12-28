<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Statistics;

use DateTimeImmutable;
use Gradmesser\Statistics\CurrentWeather;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class CurrentWeatherTest extends TestCase
{
    /** 13:00 in Berlin; Zeitraum seit dem Stichtag 25.12.: 26. bis 28.12. */
    private const NOON = '2026-12-28T12:00:00Z';

    /**
     * @param array<string, array{max: ?int, min: ?int}> $daily
     * @param list<array{measured_at_utc: string, max_tenths: ?int, min_tenths: ?int}> $tenMinutes
     * @return ?array{from: string, min_tenths: ?int, max_tenths: ?int}
     */
    private static function period(array $daily, array $tenMinutes, string $now = self::NOON): ?array
    {
        return CurrentWeather::build(new DateTimeImmutable($now), null, $daily, $tenMinutes, null, null)['period'];
    }

    /**
     * @return list<array{measured_at_utc: string, max_tenths: ?int, min_tenths: ?int}>
     */
    private static function tenMinutes(string $utc, ?int $max, ?int $min): array
    {
        return [['measured_at_utc' => $utc, 'max_tenths' => $max, 'min_tenths' => $min]];
    }

    /**
     * @return array<string, array{string, list<string>}>
     */
    public static function periods(): array
    {
        return [
            'mitten im Slot' => ['2026-12-28', ['2026-12-26', '2026-12-27', '2026-12-28']],
            'Stichtag heute gehört noch dazu' => ['2026-12-25', ['2026-12-21', '2026-12-22', '2026-12-23',
                '2026-12-24', '2026-12-25']],
            'erster Tag nach dem Stichtag' => ['2026-12-26', ['2026-12-26']],
            'Jahreswechsel' => ['2027-01-03', ['2027-01-01', '2027-01-02', '2027-01-03']],
            '29. Februar' => ['2028-03-01', ['2028-03-01']],
            'Stichtag 29. Februar' => ['2028-02-29', ['2028-02-26', '2028-02-27', '2028-02-28', '2028-02-29']],
        ];
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('periods')]
    public function testPeriodRunsFromTheDayAfterTheLastReadingDate(string $today, array $expected): void
    {
        self::assertSame($expected, CurrentWeather::periodDays($today));
    }

    public function testShowsEverythingThatIsFresh(): void
    {
        $weather = CurrentWeather::build(
            new DateTimeImmutable(self::NOON),
            'Musterstadt-Süd',
            ['2026-12-26' => ['max' => 51, 'min' => -23], '2026-12-27' => ['max' => 80, 'min' => 4]],
            self::tenMinutes('2026-12-28T11:50:00Z', 66, 12),
            ['measured_at_utc' => '2026-12-28T11:50:00Z', 'temperature_tenths' => 64],
            ['observed_at_utc' => '2026-12-28T11:00:00Z', 'present_weather' => 4],
        );

        self::assertSame([
            'station_name' => 'Musterstadt-Süd',
            'temperature' => ['tenths' => 64, 'measured_at' => '2026-12-28T11:50:00Z'],
            'period' => ['from' => '2026-12-26', 'min_tenths' => -23, 'max_tenths' => 80],
            'weather' => ['code' => 4, 'is_day' => true, 'observed_at' => '2026-12-28T11:00:00Z'],
        ], $weather);
    }

    public function testNothingStoredGivesOnlyTheName(): void
    {
        self::assertSame(
            ['station_name' => null, 'temperature' => null, 'period' => null, 'weather' => null],
            CurrentWeather::build(new DateTimeImmutable(self::NOON), null, [], [], null, null),
        );
    }

    public function testValuesOlderThanThreeHoursAreNotShown(): void
    {
        $build = static fn (string $time): array => CurrentWeather::build(
            new DateTimeImmutable(self::NOON),
            null,
            [],
            [],
            ['measured_at_utc' => $time, 'temperature_tenths' => 0],
            ['observed_at_utc' => $time, 'present_weather' => 1],
        );

        $old = $build('2026-12-28T08:59:59Z');
        $edge = $build('2026-12-28T09:00:00Z');

        self::assertNull($old['temperature']);
        self::assertNull($old['weather']);
        self::assertSame(['tenths' => 0, 'measured_at' => '2026-12-28T09:00:00Z'], $edge['temperature']);
        self::assertSame(1, $edge['weather']['code'] ?? null);
    }

    public function testTenMinuteValuesFillDaysWithoutDailyValues(): void
    {
        // Die Tageswerte kommen erst am Folgetag; für gestern fehlt TXK noch.
        $period = self::period(
            ['2026-12-26' => ['max' => 51, 'min' => -23], '2026-12-27' => ['max' => null, 'min' => 4]],
            [
                ...self::tenMinutes('2026-12-27T13:00:00Z', 95, 30),
                ...self::tenMinutes('2026-12-27T14:00:00Z', 97, null),
                ...self::tenMinutes('2026-12-27T15:00:00Z', null, 20),
            ],
        );

        self::assertSame(['from' => '2026-12-26', 'min_tenths' => -23, 'max_tenths' => 97], $period);
    }

    public function testDailyValuesWinOverTenMinuteValues(): void
    {
        $period = self::period(
            ['2026-12-26' => ['max' => 51, 'min' => -23], '2026-12-27' => ['max' => 80, 'min' => 4]],
            self::tenMinutes('2026-12-27T13:00:00Z', 120, -90),
        );

        self::assertSame(['from' => '2026-12-26', 'min_tenths' => -23, 'max_tenths' => 80], $period);
    }

    public function testTenMinuteValuesCountForTheLocalDay(): void
    {
        // 23:30 UTC ist in Berlin schon der 28.12.
        $period = self::period(
            ['2026-12-26' => ['max' => 51, 'min' => -23], '2026-12-27' => ['max' => 80, 'min' => 4]],
            self::tenMinutes('2026-12-27T23:30:00Z', 90, -40),
        );

        self::assertSame(['from' => '2026-12-26', 'min_tenths' => -40, 'max_tenths' => 90], $period);
    }

    public function testMissingPastDayGivesNoExtreme(): void
    {
        $period = self::period(
            ['2026-12-26' => ['max' => 51, 'min' => null], '2026-12-27' => ['max' => 80, 'min' => 4]],
            self::tenMinutes('2026-12-28T11:00:00Z', 66, 12),
        );

        self::assertSame(['from' => '2026-12-26', 'min_tenths' => null, 'max_tenths' => 80], $period);
    }

    public function testPeriodIsNullWhenBothExtremesAreMissing(): void
    {
        self::assertNull(self::period(['2026-12-27' => ['max' => 80, 'min' => 4]], []));
    }

    public function testTodayMayStillBeMissing(): void
    {
        // 00:10 in Berlin: für den heutigen Tag gibt es noch keinen Wert.
        $period = self::period(
            ['2026-12-26' => ['max' => 51, 'min' => -23]],
            [],
            '2026-12-26T23:10:00Z',
        );

        self::assertSame(['from' => '2026-12-26', 'min_tenths' => -23, 'max_tenths' => 51], $period);
        self::assertNull(self::period([], [], '2026-12-25T23:10:00Z'));
    }

    public function testNegativeAndZeroValuesCount(): void
    {
        $period = self::period(
            ['2026-12-26' => ['max' => 0, 'min' => -150], '2026-12-27' => ['max' => -5, 'min' => -120]],
            self::tenMinutes('2026-12-28T11:00:00Z', -10, -100),
        );

        self::assertSame(['from' => '2026-12-26', 'min_tenths' => -150, 'max_tenths' => 0], $period);
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function daylight(): array
    {
        return [
            'Wintermittag' => [self::NOON, true],
            'Winterabend' => ['2026-12-28T17:00:00Z', false],
            'Wintermorgen vor Sonnenaufgang' => ['2026-12-28T06:30:00Z', false],
            'Sommermorgen nach Sonnenaufgang' => ['2026-06-21T03:30:00Z', true],
            'Sommernacht' => ['2026-06-21T02:30:00Z', false],
            'Sommerabend vor Sonnenuntergang' => ['2026-06-21T19:00:00Z', true],
        ];
    }

    #[DataProvider('daylight')]
    public function testKnowsDayAndNightForTheSymbol(string $now, bool $isDay): void
    {
        $weather = CurrentWeather::build(
            new DateTimeImmutable($now),
            null,
            [],
            [],
            null,
            ['observed_at_utc' => $now, 'present_weather' => 1],
        )['weather'];

        self::assertSame($isDay, $weather['is_day'] ?? null);
    }
}
