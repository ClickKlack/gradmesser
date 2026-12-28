<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Scheduling;

use DateTimeImmutable;
use Gradmesser\Repository\CurrentWeatherRepository;
use Gradmesser\Repository\SettingsRepository;
use Gradmesser\Repository\TransactionRunner;
use Gradmesser\Scheduling\CurrentWeatherTask;
use Gradmesser\Scheduling\TaskState;
use Gradmesser\Settings\StationSetting;
use Gradmesser\Station\CurrentWeatherUpdater;
use Gradmesser\Station\DwdClient;
use Gradmesser\Station\StationId;
use Gradmesser\Station\WeatherReportId;
use Gradmesser\Tests\Support\DwdArchiveBuilder;
use Gradmesser\Tests\Support\FixedClock;
use Gradmesser\Tests\Support\TemporaryDirectory;
use Gradmesser\Tests\Support\TestDatabase;
use PDO;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class CurrentWeatherTaskTest extends TestCase
{
    private PDO $pdo;
    private StationSetting $setting;
    private TemporaryDirectory $directory;
    /** @var list<string> */
    private array $requested = [];

    protected function setUp(): void
    {
        $this->pdo = TestDatabase::create();
        $this->directory = new TemporaryDirectory();
        $this->setting = new StationSetting(
            new SettingsRepository($this->pdo, FixedClock::at('2026-12-28T10:00:00Z')),
        );
    }

    protected function tearDown(): void
    {
        $this->directory->remove();
    }

    private function task(): CurrentWeatherTask
    {
        $archive = (string) file_get_contents(DwdArchiveBuilder::tenMinuteTemperatures(
            $this->directory->path . '/tu.zip',
            ['202612280950;    2;  986.1;   6.9;   6.2;  80.9;   3.9'],
        ));
        $http = new MockHttpClient(function (string $method, string $url) use ($archive): MockResponse {
            $this->requested[] = $url;

            return str_ends_with($url, '.zip')
                ? new MockResponse($archive)
                : new MockResponse("surface observations;present_weather\r\nP0042;CODE_TABLE\r\nDatum;x\r\n");
        });

        return new CurrentWeatherTask($this->setting, new CurrentWeatherUpdater(
            new DwdClient($http),
            new CurrentWeatherRepository($this->pdo, FixedClock::at('2026-12-28T10:00:00Z')),
            new TransactionRunner($this->pdo),
            $this->directory->path,
        ));
    }

    private function due(string $now, ?string $started = null): bool
    {
        return $this->task()->isDue(
            new TaskState('current_weather', $started === null ? null : new DateTimeImmutable($started)),
            new DateTimeImmutable($now),
        );
    }

    public function testIsShortAndNamed(): void
    {
        self::assertSame('current_weather', $this->task()->name());
        self::assertFalse($this->task()->isLong());
    }

    public function testNeverDueWithoutStation(): void
    {
        self::assertFalse($this->due('2026-12-28T10:00:00Z'));
    }

    public function testDueAboutEveryHalfHour(): void
    {
        $this->setting->setId(StationId::fromInput('42'));

        self::assertTrue($this->due('2026-12-28T03:00:00Z'));
        // Cron alle 15 Minuten: der nächste Lauf ist zu früh, der übernächste fällig.
        self::assertFalse($this->due('2026-12-28T10:15:00Z', '2026-12-28T10:00:05Z'));
        self::assertFalse($this->due('2026-12-28T10:25:04Z', '2026-12-28T10:00:05Z'));
        self::assertTrue($this->due('2026-12-28T10:25:05Z', '2026-12-28T10:00:05Z'));
        self::assertTrue($this->due('2026-12-28T10:30:00Z', '2026-12-28T10:00:05Z'));
    }

    public function testRunLoadsTheValuesOfTheStation(): void
    {
        $this->setting->setId(StationId::fromInput('42'));
        $this->setting->setWeatherReportId(WeatherReportId::fromInput('P0042'));

        $this->task()->run(new DateTimeImmutable('2026-12-28T10:00:00Z'));

        self::assertSame([
            DwdClient::BASE_URL . '10_minutes/air_temperature/now/10minutenwerte_TU_00042_now.zip',
            DwdClient::BASE_URL . '10_minutes/extreme_temperature/now/10minutenwerte_extrema_temp_00042_now.zip',
            DwdClient::WEATHER_REPORT_URL . 'P0042-BEOB.csv',
        ], $this->requested);
    }

    public function testRunWithoutStationDoesNothing(): void
    {
        $this->task()->run(new DateTimeImmutable('2026-12-28T10:00:00Z'));

        self::assertSame([], $this->requested);
    }
}
