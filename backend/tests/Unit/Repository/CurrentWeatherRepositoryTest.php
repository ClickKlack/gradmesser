<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Repository;

use Gradmesser\Repository\CurrentWeatherRepository;
use Gradmesser\Tests\Support\FixedClock;
use Gradmesser\Tests\Support\Sql;
use Gradmesser\Tests\Support\TestDatabase;
use PDO;
use PHPUnit\Framework\TestCase;

final class CurrentWeatherRepositoryTest extends TestCase
{
    private PDO $pdo;
    private FixedClock $clock;
    private CurrentWeatherRepository $weather;

    protected function setUp(): void
    {
        $this->pdo = TestDatabase::create();
        $this->clock = FixedClock::at('2026-12-28T20:00:00Z');
        $this->weather = new CurrentWeatherRepository($this->pdo, $this->clock);
    }

    public function testTemperaturesAndExtremesFillTheSameRow(): void
    {
        self::assertSame(2, $this->weather->saveTemperatures('00042', [
            ['measured_at_utc' => '2026-12-28T19:40:00Z', 'temperature_tenths' => 0],
            ['measured_at_utc' => '2026-12-28T19:50:00Z', 'temperature_tenths' => 69],
        ]));
        $this->clock->advance('+30 minutes');
        self::assertSame(1, $this->weather->saveExtremes('00042', [
            ['measured_at_utc' => '2026-12-28T19:50:00Z', 'max_tenths' => 70, 'min_tenths' => -5],
        ]));
        $this->weather->saveTemperatures('00042', [
            ['measured_at_utc' => '2026-12-28T19:50:00Z', 'temperature_tenths' => 68],
        ]);

        self::assertSame([
            ['measured_at_utc' => '2026-12-28T19:40:00Z', 'temperature_tenths' => 0, 'max_tenths' => null,
                'min_tenths' => null, 'updated_at' => '2026-12-28T20:00:00Z'],
            ['measured_at_utc' => '2026-12-28T19:50:00Z', 'temperature_tenths' => 68, 'max_tenths' => 70,
                'min_tenths' => -5, 'updated_at' => '2026-12-28T20:30:00Z'],
        ], Sql::query(
            $this->pdo,
            'SELECT measured_at_utc, temperature_tenths, max_tenths, min_tenths, updated_at
             FROM station_ten_minute_values ORDER BY measured_at_utc',
        )->fetchAll(PDO::FETCH_ASSOC));
    }

    public function testExtremesAreReplacedByNewerFigures(): void
    {
        $this->weather->saveExtremes('00042', [
            ['measured_at_utc' => '2026-12-28T19:50:00Z', 'max_tenths' => 70, 'min_tenths' => 60],
        ]);
        $this->weather->saveExtremes('00042', [
            ['measured_at_utc' => '2026-12-28T19:50:00Z', 'max_tenths' => null, 'min_tenths' => 61],
        ]);

        self::assertSame(
            [['measured_at_utc' => '2026-12-28T19:50:00Z', 'max_tenths' => null, 'min_tenths' => 61]],
            $this->weather->extremesSince('00042', '2026-12-28T00:00:00Z'),
        );
    }

    public function testLatestTemperatureSkipsMissingValuesAndOtherStations(): void
    {
        self::assertNull($this->weather->latestTemperature('00042'));
        $this->weather->saveTemperatures('00042', [
            ['measured_at_utc' => '2026-12-28T19:40:00Z', 'temperature_tenths' => -12],
            ['measured_at_utc' => '2026-12-28T19:50:00Z', 'temperature_tenths' => null],
        ]);
        $this->weather->saveTemperatures('00043', [
            ['measured_at_utc' => '2026-12-28T20:00:00Z', 'temperature_tenths' => 50],
        ]);

        self::assertSame(
            ['measured_at_utc' => '2026-12-28T19:40:00Z', 'temperature_tenths' => -12],
            $this->weather->latestTemperature('00042'),
        );
    }

    public function testExtremesSinceStartAtTheGivenTime(): void
    {
        $this->weather->saveExtremes('00042', [
            ['measured_at_utc' => '2026-12-27T22:50:00Z', 'max_tenths' => 1, 'min_tenths' => 0],
            ['measured_at_utc' => '2026-12-27T23:00:00Z', 'max_tenths' => 2, 'min_tenths' => 1],
            ['measured_at_utc' => '2026-12-28T10:00:00Z', 'max_tenths' => 3, 'min_tenths' => 2],
        ]);
        $this->weather->saveExtremes('00043', [
            ['measured_at_utc' => '2026-12-28T10:00:00Z', 'max_tenths' => 9, 'min_tenths' => 9],
        ]);

        self::assertSame(
            ['2026-12-27T23:00:00Z', '2026-12-28T10:00:00Z'],
            array_column($this->weather->extremesSince('00042', '2026-12-27T23:00:00Z'), 'measured_at_utc'),
        );
    }

    public function testLatestReportSkipsHoursWithoutCode(): void
    {
        self::assertNull($this->weather->latestReport('P0042'));
        self::assertSame(3, $this->weather->saveReports('P0042', [
            ['observed_at_utc' => '2026-12-28T19:00:00Z', 'present_weather' => null],
            ['observed_at_utc' => '2026-12-28T18:00:00Z', 'present_weather' => 4],
            ['observed_at_utc' => '2026-12-28T17:00:00Z', 'present_weather' => 2],
        ]));
        $this->weather->saveReports('P0043', [['observed_at_utc' => '2026-12-28T19:00:00Z', 'present_weather' => 27]]);

        self::assertSame(
            ['observed_at_utc' => '2026-12-28T18:00:00Z', 'present_weather' => 4],
            $this->weather->latestReport('P0042'),
        );
    }

    public function testRepeatedReportReplacesTheCode(): void
    {
        $this->weather->saveReports('P0042', [
            ['observed_at_utc' => '2026-12-28T19:00:00Z', 'present_weather' => null],
        ]);
        $this->weather->saveReports('P0042', [['observed_at_utc' => '2026-12-28T19:00:00Z', 'present_weather' => 8]]);

        self::assertSame(
            ['observed_at_utc' => '2026-12-28T19:00:00Z', 'present_weather' => 8],
            $this->weather->latestReport('P0042'),
        );
        self::assertSame(1, (int) Sql::query($this->pdo, 'SELECT COUNT(*) FROM weather_reports')->fetchColumn());
    }

    public function testPruneDeletesOnlyOlderRows(): void
    {
        $this->weather->saveTemperatures('00042', [
            ['measured_at_utc' => '2026-12-14T19:50:00Z', 'temperature_tenths' => 1],
            ['measured_at_utc' => '2026-12-14T20:00:00Z', 'temperature_tenths' => 2],
        ]);
        $this->weather->saveReports('P0042', [
            ['observed_at_utc' => '2026-12-14T19:00:00Z', 'present_weather' => 1],
            ['observed_at_utc' => '2026-12-14T20:00:00Z', 'present_weather' => 2],
        ]);

        $this->weather->pruneBefore('2026-12-14T20:00:00Z');

        self::assertSame(
            ['measured_at_utc' => '2026-12-14T20:00:00Z', 'temperature_tenths' => 2],
            $this->weather->latestTemperature('00042'),
        );
        self::assertSame(
            1,
            (int) Sql::query($this->pdo, 'SELECT COUNT(*) FROM station_ten_minute_values')->fetchColumn(),
        );
        self::assertSame(1, (int) Sql::query($this->pdo, 'SELECT COUNT(*) FROM weather_reports')->fetchColumn());
    }
}
