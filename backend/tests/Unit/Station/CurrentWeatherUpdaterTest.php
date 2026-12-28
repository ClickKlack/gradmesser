<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Station;

use DateTimeImmutable;
use Gradmesser\Repository\CurrentWeatherRepository;
use Gradmesser\Repository\TransactionRunner;
use Gradmesser\Station\CurrentWeatherUpdater;
use Gradmesser\Station\DwdClient;
use Gradmesser\Station\StationException;
use Gradmesser\Station\StationId;
use Gradmesser\Station\WeatherReportId;
use Gradmesser\Tests\Support\DwdArchiveBuilder;
use Gradmesser\Tests\Support\FixedClock;
use Gradmesser\Tests\Support\Sql;
use Gradmesser\Tests\Support\TemporaryDirectory;
use Gradmesser\Tests\Support\TestDatabase;
use PDO;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class CurrentWeatherUpdaterTest extends TestCase
{
    private const NOW = '2026-12-28T20:20:00Z';
    private const TEMPERATURE = DwdClient::BASE_URL . '10_minutes/air_temperature/now/10minutenwerte_TU_00042_now.zip';
    private const EXTREMES = DwdClient::BASE_URL
        . '10_minutes/extreme_temperature/now/10minutenwerte_extrema_temp_00042_now.zip';
    private const REPORT = DwdClient::WEATHER_REPORT_URL . 'P0042-BEOB.csv';
    private const CSV = "surface observations;Parameter description;cloud_cover_total;present_weather\r\n"
        . "P0042;Unit;%;CODE_TABLE\r\n"
        . "Datum;Uhrzeit (UTC);Wolkenbedeckung;aktuelles Wetter\r\n"
        . "28.12.26;19:00;88;4\r\n"
        . "28.12.26;18:00;63;3\r\n";

    private PDO $pdo;
    private TemporaryDirectory $directory;
    private CurrentWeatherRepository $weather;
    /** @var array<string, string> Adresse => Antwort */
    private array $server = [];
    /** @var list<string> */
    private array $requested = [];

    protected function setUp(): void
    {
        $this->pdo = TestDatabase::create();
        $this->directory = new TemporaryDirectory();
        mkdir($this->directory->path . '/tmp');
        $this->weather = new CurrentWeatherRepository($this->pdo, FixedClock::at(self::NOW));
        $this->server[self::TEMPERATURE] = (string) file_get_contents(DwdArchiveBuilder::tenMinuteTemperatures(
            $this->directory->path . '/tu.zip',
            [
                '202612281940;    2;  986.1;   7.1;   6.2;  80.9;   3.9',
                '202612281950;    2;  986.1;   6.9;   6.2;  80.9;   3.9',
            ],
        ));
        $this->server[self::EXTREMES] = (string) file_get_contents(DwdArchiveBuilder::tenMinuteExtremes(
            $this->directory->path . '/tx.zip',
            ['202612281950;    2;   7.0;  -999;   6.9;   6.2'],
        ));
        $this->server[self::REPORT] = self::CSV;
    }

    protected function tearDown(): void
    {
        $this->directory->remove();
    }

    private function updater(string $temporary = '/tmp'): CurrentWeatherUpdater
    {
        $http = new MockHttpClient(function (string $method, string $url): MockResponse {
            $this->requested[] = $url;

            return isset($this->server[$url])
                ? new MockResponse($this->server[$url])
                : new MockResponse('', ['http_code' => 404]);
        });

        return new CurrentWeatherUpdater(
            new DwdClient($http),
            $this->weather,
            new TransactionRunner($this->pdo),
            $this->directory->path . $temporary,
        );
    }

    private static function rows(PDO $pdo, string $table): int
    {
        return (int) Sql::query($pdo, "SELECT COUNT(*) FROM {$table}")->fetchColumn();
    }

    public function testLoadsTemperaturesExtremesAndTheReport(): void
    {
        $counts = $this->updater()->update(
            StationId::fromInput('42'),
            WeatherReportId::fromInput('P0042'),
            new DateTimeImmutable(self::NOW),
        );

        self::assertSame(['temperatures' => 2, 'extremes' => 1, 'reports' => 2], $counts);
        self::assertSame([self::TEMPERATURE, self::EXTREMES, self::REPORT], $this->requested);
        self::assertSame(
            ['measured_at_utc' => '2026-12-28T19:50:00Z', 'temperature_tenths' => 69],
            $this->weather->latestTemperature('00042'),
        );
        self::assertSame(
            [['measured_at_utc' => '2026-12-28T19:50:00Z', 'max_tenths' => 70, 'min_tenths' => 69]],
            $this->weather->extremesSince('00042', '2026-12-28T19:45:00Z'),
        );
        self::assertSame(
            ['observed_at_utc' => '2026-12-28T19:00:00Z', 'present_weather' => 4],
            $this->weather->latestReport('P0042'),
        );
        self::assertSame([], glob($this->directory->path . '/tmp/*'));
    }

    public function testWithoutReportIdOnlyTemperatures(): void
    {
        $counts = $this->updater()->update(StationId::fromInput('42'), null, new DateTimeImmutable(self::NOW));

        self::assertSame(['temperatures' => 2, 'extremes' => 1, 'reports' => 0], $counts);
        self::assertNotContains(self::REPORT, $this->requested);
    }

    public function testKeepsFourteenDays(): void
    {
        $this->weather->saveTemperatures('00042', [
            ['measured_at_utc' => '2026-12-14T20:10:00Z', 'temperature_tenths' => 1],
            ['measured_at_utc' => '2026-12-14T20:20:00Z', 'temperature_tenths' => 2],
        ]);
        $this->weather->saveReports('P0042', [['observed_at_utc' => '2026-12-14T20:00:00Z', 'present_weather' => 1]]);

        $this->updater()->update(StationId::fromInput('42'), null, new DateTimeImmutable(self::NOW));

        self::assertSame(['2026-12-14T20:20:00Z', '2026-12-28T19:40:00Z', '2026-12-28T19:50:00Z'], Sql::query(
            $this->pdo,
            'SELECT measured_at_utc FROM station_ten_minute_values ORDER BY measured_at_utc',
        )->fetchAll(PDO::FETCH_COLUMN));
        self::assertSame(0, self::rows($this->pdo, 'weather_reports'));
    }

    public function testFailedReportKeepsTheTemperatures(): void
    {
        unset($this->server[self::REPORT]);

        try {
            $this->updater()->update(
                StationId::fromInput('42'),
                WeatherReportId::fromInput('P0042'),
                new DateTimeImmutable(self::NOW),
            );
            self::fail('Ausnahme erwartet');
        } catch (StationException $exception) {
            self::assertSame('Der DWD antwortet mit 404 für P0042-BEOB.csv.', $exception->getMessage());
        }
        self::assertSame(2, self::rows($this->pdo, 'station_ten_minute_values'));
    }

    public function testMissingTemperatureFileStopsBeforeAnythingIsSaved(): void
    {
        unset($this->server[self::TEMPERATURE]);

        try {
            $this->updater()->update(StationId::fromInput('42'), null, new DateTimeImmutable(self::NOW));
            self::fail('Ausnahme erwartet');
        } catch (StationException $exception) {
            self::assertStringContainsString('404', $exception->getMessage());
        }
        self::assertSame(0, self::rows($this->pdo, 'station_ten_minute_values'));
        self::assertSame([self::TEMPERATURE], $this->requested);
        self::assertSame([], glob($this->directory->path . '/tmp/*'));
    }

    public function testBrokenArchiveLeavesNoTemporaryFile(): void
    {
        $this->server[self::EXTREMES] = 'kein ZIP';

        try {
            $this->updater()->update(StationId::fromInput('42'), null, new DateTimeImmutable(self::NOW));
            self::fail('Ausnahme erwartet');
        } catch (StationException $exception) {
            self::assertSame('Das Archiv des DWD ließ sich nicht öffnen.', $exception->getMessage());
        }
        self::assertSame([], glob($this->directory->path . '/tmp/*'));
    }

    public function testMissingTemporaryDirectoryIsReported(): void
    {
        $this->expectException(StationException::class);
        $this->expectExceptionMessage('Zwischendatei für den Abruf ließ sich nicht anlegen.');

        $this->updater('/fehlt')->update(StationId::fromInput('42'), null, new DateTimeImmutable(self::NOW));
    }
}
