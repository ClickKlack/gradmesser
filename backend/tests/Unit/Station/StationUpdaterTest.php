<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Station;

use Gradmesser\Repository\SettingsRepository;
use Gradmesser\Repository\StationValueRepository;
use Gradmesser\Repository\TransactionRunner;
use Gradmesser\Settings\StationSetting;
use Gradmesser\Station\DwdClient;
use Gradmesser\Station\StationException;
use Gradmesser\Station\StationId;
use Gradmesser\Station\StationUpdater;
use Gradmesser\Tests\Support\DwdArchiveBuilder;
use Gradmesser\Tests\Support\FixedClock;
use Gradmesser\Tests\Support\Sql;
use Gradmesser\Tests\Support\TemporaryDirectory;
use Gradmesser\Tests\Support\TestDatabase;
use PDO;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class StationUpdaterTest extends TestCase
{
    private const HIST = '_19790101_20251231_hist.zip';
    private const UTC = ['19790101;;Stundenwerte in UTC'];

    private PDO $pdo;
    private TemporaryDirectory $directory;
    private StationSetting $setting;
    /** @var array<string, string> Pfad unter der Basisadresse => Antwort */
    private array $server = [];
    /** @var list<string> */
    private array $requested = [];

    protected function setUp(): void
    {
        $this->pdo = TestDatabase::create();
        $this->directory = new TemporaryDirectory();
        mkdir($this->directory->path . '/tmp');
        $clock = FixedClock::at('2026-12-28T10:00:00Z');
        $this->setting = new StationSetting(new SettingsRepository($this->pdo, $clock));
        $this->pdo->exec(
            "INSERT INTO readings (reading_date, year, month, slot, current_tenths, read_on, reading_time, source,
                created_at, updated_at) VALUES ('2026-12-20', 2026, 12, 4, 1, '2026-12-20', '17:00', 'app', 'x', 'x')"
        );
        $daily = 'daily/kl/';
        $hourly = 'hourly/air_temperature/';
        $this->serve($daily . 'historical/', 'tageswerte_KL_00042' . self::HIST, DwdArchiveBuilder::daily(
            $this->directory->path . '/dh.zip',
            ['19790101;   10;  -3.7;  -8.0', '20251231;   10;   1.0;   0.0'],
        ));
        $this->serve($daily . 'recent/', 'tageswerte_KL_00042_akt.zip', DwdArchiveBuilder::daily(
            $this->directory->path . '/dr.zip',
            ['20251231;    1;   2.0;  -1.0', '20261227;    1;   8.3;   2.2'],
        ));
        $this->serve($hourly . 'historical/', 'stundenwerte_TU_00042' . self::HIST, DwdArchiveBuilder::hourly(
            $this->directory->path . '/hh.zip',
            ['2025122016;    1;   1.0'],
            self::UTC,
        ));
        $this->serve($hourly . 'recent/', 'stundenwerte_TU_00042_akt.zip', DwdArchiveBuilder::hourly(
            $this->directory->path . '/hr.zip',
            ['2026122016;    1;   3.9', '2026122017;    1;   3.5'],
            self::UTC,
        ));
    }

    protected function tearDown(): void
    {
        $this->directory->remove();
    }

    private function serve(string $directory, string $file, string $archive): void
    {
        $this->server[$directory] = ($this->server[$directory] ?? '') . '<a href="' . $file . '">' . $file . '</a>';
        $this->server[$directory . $file] = (string) file_get_contents($archive);
    }

    private function updater(): StationUpdater
    {
        $http = new MockHttpClient(function (string $method, string $url): MockResponse {
            $path = substr($url, strlen(DwdClient::BASE_URL));
            $this->requested[] = $path;

            return isset($this->server[$path])
                ? new MockResponse($this->server[$path])
                : new MockResponse('', ['http_code' => 404]);
        });

        return new StationUpdater(
            new DwdClient($http),
            new StationValueRepository($this->pdo, FixedClock::at('2026-12-28T10:00:00Z')),
            $this->setting,
            new TransactionRunner($this->pdo),
            $this->directory->path . '/tmp',
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function daily(): array
    {
        /** @var list<array<string, mixed>> */
        return Sql::query($this->pdo, 'SELECT value_date, max_tenths, min_tenths FROM station_daily_values
            ORDER BY value_date')->fetchAll(PDO::FETCH_ASSOC);
    }

    public function testFirstLoadTakesHistoricalThenRecent(): void
    {
        $id = StationId::fromInput('42');

        self::assertSame(['daily' => 4, 'hourly' => 2], $this->updater()->update($id, true, '2026-12-28'));

        self::assertSame(
            [
                ['value_date' => '1979-01-01', 'max_tenths' => -37, 'min_tenths' => -80],
                ['value_date' => '2025-12-31', 'max_tenths' => 20, 'min_tenths' => -10],
                ['value_date' => '2026-12-27', 'max_tenths' => 83, 'min_tenths' => 22],
            ],
            $this->daily(),
        );
        self::assertSame(
            [
                ['measured_at_utc' => '2026-12-20T16:00:00Z', 'temperature_tenths' => 39],
                ['measured_at_utc' => '2026-12-20T17:00:00Z', 'temperature_tenths' => 35],
            ],
            Sql::query($this->pdo, 'SELECT measured_at_utc, temperature_tenths FROM station_hourly_values')
                ->fetchAll(PDO::FETCH_ASSOC),
        );
        self::assertSame('Musterstadt-Süd', $this->setting->name());
        self::assertSame('2026-12-28', $this->setting->historicalLoadedOn($id));
        self::assertSame(['.', '..'], scandir($this->directory->path . '/tmp'));
    }

    public function testDailyRunTakesOnlyRecent(): void
    {
        $id = StationId::fromInput('42');

        self::assertSame(['daily' => 2, 'hourly' => 2], $this->updater()->update($id, false, '2026-12-28'));

        self::assertNotContains('daily/kl/historical/', $this->requested);
        self::assertNull($this->setting->historicalLoadedOn($id));
    }

    public function testStationWithoutHourlyValuesStillWorks(): void
    {
        $this->server['hourly/air_temperature/recent/'] = '<a href="stundenwerte_TU_00043_akt.zip">x</a>';

        self::assertSame(
            ['daily' => 2, 'hourly' => 0],
            $this->updater()->update(StationId::fromInput('42'), false, '2026-12-28'),
        );
    }

    public function testUnknownStationIsReported(): void
    {
        $this->expectException(StationException::class);
        $this->expectExceptionMessage(
            'Beim DWD gibt es kein Archiv daily/kl/historical/ für diese Station. Stimmt die Stations-ID?',
        );

        $this->updater()->update(StationId::fromInput('43'), true, '2026-12-28');
    }

    public function testBrokenArchiveLeavesNothingBehind(): void
    {
        $this->server['daily/kl/recent/tageswerte_KL_00042_akt.zip'] = 'Wartungsarbeiten';

        try {
            $this->updater()->update(StationId::fromInput('42'), false, '2026-12-28');
            self::fail('Ausnahme erwartet');
        } catch (StationException $exception) {
            self::assertSame('Das Archiv des DWD ließ sich nicht öffnen.', $exception->getMessage());
        }
        self::assertSame([], $this->daily());
        self::assertSame(['.', '..'], scandir($this->directory->path . '/tmp'));
    }

    public function testUnusableTemporaryFolderIsReported(): void
    {
        $updater = new StationUpdater(
            new DwdClient(new MockHttpClient(fn (string $m, string $url): MockResponse => new MockResponse(
                $this->server[substr($url, strlen(DwdClient::BASE_URL))] ?? '',
            ))),
            new StationValueRepository($this->pdo, FixedClock::at('2026-12-28T10:00:00Z')),
            $this->setting,
            new TransactionRunner($this->pdo),
            $this->directory->path . '/fehlt',
        );

        $this->expectException(StationException::class);
        $this->expectExceptionMessage('Zwischendatei für den Abruf ließ sich nicht anlegen.');

        $updater->update(StationId::fromInput('42'), false, '2026-12-28');
    }
}
