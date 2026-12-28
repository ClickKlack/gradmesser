<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Scheduling;

use DateTimeImmutable;
use Gradmesser\Repository\SettingsRepository;
use Gradmesser\Repository\StationValueRepository;
use Gradmesser\Repository\TransactionRunner;
use Gradmesser\Scheduling\StationTask;
use Gradmesser\Scheduling\TaskState;
use Gradmesser\Settings\StationSetting;
use Gradmesser\Station\DwdClient;
use Gradmesser\Station\StationId;
use Gradmesser\Station\StationUpdater;
use Gradmesser\Tests\Support\DwdArchiveBuilder;
use Gradmesser\Tests\Support\FixedClock;
use Gradmesser\Tests\Support\TemporaryDirectory;
use Gradmesser\Tests\Support\TestDatabase;
use PDO;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Stringable;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class StationTaskTest extends TestCase
{
    private PDO $pdo;
    private StationSetting $setting;
    /** @var list<string> */
    private array $requested = [];
    /** @var list<array{string, array<mixed>}> */
    private array $logged = [];
    /** @var array<string, string> */
    private array $server = [];

    protected function setUp(): void
    {
        $this->pdo = TestDatabase::create();
        $this->setting = new StationSetting(
            new SettingsRepository($this->pdo, FixedClock::at('2026-12-28T10:00:00Z')),
        );
    }

    private function task(): StationTask
    {
        $http = new MockHttpClient(function (string $method, string $url): MockResponse {
            $path = substr($url, strlen(DwdClient::BASE_URL));
            $this->requested[] = $path;

            return new MockResponse($this->server[$path] ?? '<a href="nichts.zip">nichts.zip</a>');
        });
        $logged = &$this->logged;

        return new StationTask(
            $this->setting,
            new StationUpdater(
                new DwdClient($http),
                new StationValueRepository($this->pdo, FixedClock::at('2026-12-28T10:00:00Z')),
                $this->setting,
                new TransactionRunner($this->pdo),
                sys_get_temp_dir(),
            ),
            new class ($logged) extends AbstractLogger {
                /** @param list<array{string, array<mixed>}> $logged */
                public function __construct(private array &$logged)
                {
                }

                public function log($level, string|Stringable $message, array $context = []): void
                {
                    $this->logged[] = [(string) $message, $context];
                }
            },
        );
    }

    private function due(string $now, ?string $success = null, ?string $failure = null, int $failures = 0): bool
    {
        $time = static fn (?string $value): ?DateTimeImmutable
            => $value === null ? null : new DateTimeImmutable($value);

        return $this->task()->isDue(
            new TaskState('station', null, $time($success), $time($failure), $failures),
            new DateTimeImmutable($now),
        );
    }

    private function loaded(string $date): void
    {
        $this->setting->setId(StationId::fromInput('42'));
        $this->setting->markHistoricalLoaded(StationId::fromInput('42'), $date);
    }

    public function testIsLongAndNamed(): void
    {
        self::assertSame('station', $this->task()->name());
        self::assertTrue($this->task()->isLong());
    }

    public function testNeverDueWithoutStation(): void
    {
        self::assertFalse($this->due('2026-12-28T10:00:00Z'));
    }

    public function testNewStationIsLoadedRightAwayEvenAtNight(): void
    {
        $this->setting->setId(StationId::fromInput('42'));

        self::assertTrue($this->due('2026-12-28T22:00:00Z', '2026-12-28T04:05:00Z'));
        self::assertFalse($this->due('2026-12-28T22:00:00Z', null, '2026-12-28T21:30:00Z', 1));
    }

    public function testDailyRunFrom0500Berlin(): void
    {
        $this->loaded('2026-12-01');

        // 03:59 UTC ist im Winter 04:59 in Berlin.
        self::assertFalse($this->due('2026-12-28T03:59:00Z'));
        self::assertTrue($this->due('2026-12-28T04:00:00Z'));
        self::assertFalse($this->due('2026-12-28T10:00:00Z', '2026-12-28T04:05:00Z'));
    }

    public function testHistoricalArchiveAgainAfterOneYear(): void
    {
        $this->loaded('2025-12-29');
        self::assertFalse($this->due('2026-12-28T02:00:00Z'));

        $this->loaded('2025-12-28');
        self::assertTrue($this->due('2026-12-28T02:00:00Z'));
    }

    public function testRunLoadsHistoricalOnlyWhenNeeded(): void
    {
        $this->loaded('2026-12-01');
        $directory = new TemporaryDirectory();
        $this->server['daily/kl/recent/'] = '<a href="tageswerte_KL_00042_akt.zip">x</a>';
        $this->server['daily/kl/recent/tageswerte_KL_00042_akt.zip'] = (string) file_get_contents(
            DwdArchiveBuilder::daily($directory->path . '/d.zip', ['20261227;    1;   8.3;   2.2']),
        );
        $directory->remove();

        $this->task()->run(new DateTimeImmutable('2026-12-28T04:00:00Z'));

        self::assertNotContains('daily/kl/historical/', $this->requested);
        self::assertSame(
            [['Wetterstation aktualisiert', ['station' => '00042', 'historical' => false, 'daily' => 1,
                'hourly' => 0]]],
            $this->logged,
        );
    }

    public function testRunFailsWhenTheStationIsUnknown(): void
    {
        $this->setting->setId(StationId::fromInput('42'));

        $this->expectExceptionMessage('Beim DWD gibt es kein Archiv daily/kl/historical/');

        $this->task()->run(new DateTimeImmutable('2026-12-28T04:00:00Z'));
    }

    public function testRunWithoutStationDoesNothing(): void
    {
        $this->task()->run(new DateTimeImmutable('2026-12-28T04:00:00Z'));

        self::assertSame([], $this->requested);
    }
}
