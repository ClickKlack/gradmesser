<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Maintenance;

use Gradmesser\Deploy\UpdateLock;
use Gradmesser\Maintenance\MaintenanceApplier;
use Gradmesser\Maintenance\MaintenanceException;
use Gradmesser\Maintenance\MaintenancePlanner;
use Gradmesser\Repository\MaintenancePlanRepository;
use Gradmesser\Repository\MaintenanceWriteRepository;
use Gradmesser\Repository\ReadingRepository;
use Gradmesser\Repository\SettingsRepository;
use Gradmesser\Repository\TransactionRunner;
use Gradmesser\Tests\Support\FixedClock;
use Gradmesser\Tests\Support\TemporaryDirectory;
use Gradmesser\Tests\Support\Sql;
use Gradmesser\Tests\Support\TestDatabase;
use PDO;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use RuntimeException;
use Stringable;

final class MaintenanceApplierTest extends TestCase
{
    private PDO $pdo;
    private FixedClock $clock;
    private TemporaryDirectory $directory;
    /** @var list<string> */
    private array $events = [];
    /** @var list<array{string, array<mixed>}> */
    private array $logged = [];
    private bool $backupFails = false;
    private ?string $concurrentPlan = null;

    protected function setUp(): void
    {
        $this->pdo = TestDatabase::create();
        $this->clock = FixedClock::at('2026-12-28T10:00:00Z');
        $this->directory = new TemporaryDirectory();
    }

    protected function tearDown(): void
    {
        $this->directory->remove();
    }

    private function applier(): MaintenanceApplier
    {
        $logged = &$this->logged;
        $logger = new class ($logged) extends AbstractLogger {
            /** @param list<array{string, array<mixed>}> $logged */
            public function __construct(private array &$logged)
            {
            }

            public function log($level, string|Stringable $message, array $context = []): void
            {
                $this->logged[] = [(string) $message, $context];
            }
        };

        return new MaintenanceApplier(
            new MaintenancePlanRepository($this->pdo),
            new ReadingRepository($this->pdo, $this->clock),
            new MaintenanceWriteRepository($this->pdo, $this->clock),
            new SettingsRepository($this->pdo, $this->clock),
            new TransactionRunner($this->pdo),
            $this->clock,
            UpdateLock::inProject($this->directory->path),
            function (): string {
                if ($this->backupFails) {
                    throw new RuntimeException('Platte voll.');
                }
                if ($this->concurrentPlan !== null) {
                    $plans = new MaintenancePlanRepository($this->pdo);
                    $plans->markApplied($this->concurrentPlan, $this->clock->now());
                }
                $this->events[] = 'backup';

                return 'gradmesser-maintenance-2026-12-28-110000.sqlite';
            },
            function (string $plan, string $reason, int $count): void {
                $this->events[] = "mail {$plan} {$reason} {$count}";
            },
            $logger,
        );
    }

    /**
     * @param list<array<string, mixed>> $changes
     */
    private function plan(array $changes): string
    {
        return (new MaintenancePlanner(
            new ReadingRepository($this->pdo, $this->clock),
            new SettingsRepository($this->pdo, $this->clock),
            new MaintenancePlanRepository($this->pdo),
            $this->clock,
        ))->plan(['reason' => 'Tippfehler', 'changes' => $changes])['hash'];
    }

    /**
     * @return array<string, mixed>|false
     */
    private function row(string $date): array|false
    {
        $statement = $this->pdo->prepare(
            'SELECT current_tenths, min_tenths, note, source, version FROM readings WHERE reading_date = ?'
        );
        $statement->execute([$date]);

        return $statement->fetch(PDO::FETCH_ASSOC);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function history(): array
    {
        /** @var list<array<string, mixed>> */
        return Sql::query(
            $this->pdo,
            'SELECT reading_date, old_values, new_values, actor, reason, user_id FROM reading_history ORDER BY id'
        )->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function testWritesEverythingAfterTheBackupAndRecordsHistory(): void
    {
        MaintenancePlannerTest::reading($this->pdo, '2026-12-25', 15, null, null, 'Nebel');
        MaintenancePlannerTest::reading($this->pdo, '2026-12-20', -5);
        $hash = $this->plan([
            ['reading' => '2026-12-25', 'set' => ['current_tenths' => 18, 'note' => null]],
            ['reading' => '2026-12-20', 'delete' => true],
            ['reading' => '2026-12-15', 'set' => ['min_tenths' => -3]],
            ['setting' => 'target_time', 'value' => '18:00'],
        ]);

        $result = $this->applier()->apply($hash);

        self::assertSame(
            ['hash' => $hash, 'backup' => 'gradmesser-maintenance-2026-12-28-110000.sqlite', 'changes' => 4],
            $result,
        );
        self::assertSame(['backup', "mail {$hash} Tippfehler 4"], $this->events);
        self::assertSame(
            ['current_tenths' => 18, 'min_tenths' => null, 'note' => null, 'source' => 'import', 'version' => 2],
            $this->row('2026-12-25'),
        );
        self::assertFalse($this->row('2026-12-20'));
        self::assertSame(
            ['current_tenths' => null, 'min_tenths' => -3, 'note' => null, 'source' => 'app', 'version' => 1],
            $this->row('2026-12-15'),
        );
        self::assertSame('18:00', (new SettingsRepository($this->pdo, $this->clock))->get('target_time'));
        $history = $this->history();
        self::assertSame(['2026-12-25', '2026-12-20', '2026-12-15'], array_column($history, 'reading_date'));
        self::assertSame(['maintenance'], array_unique(array_column($history, 'actor')));
        self::assertSame(['Tippfehler'], array_unique(array_column($history, 'reason')));
        self::assertSame([null], array_unique(array_column($history, 'user_id')));
        self::assertNull($history[1]['new_values']);
        self::assertNull($history[2]['old_values']);
        self::assertStringContainsString('"note":"Nebel"', (string) $history[0]['old_values']);
        self::assertSame(
            [
                ['Wartung: Einstellung geändert', ['key' => 'target_time']],
                ['Wartung: Plan ausgeführt', ['plan' => $hash, 'changes' => 4]],
            ],
            $this->logged,
        );
        self::assertNotNull((new MaintenancePlanRepository($this->pdo))->find($hash)['applied_at'] ?? null);
    }

    public function testSettingCanFallBackToItsDefault(): void
    {
        $this->pdo->exec(
            "INSERT INTO settings (key, value, updated_at) VALUES ('report_recipient', 'a@example.org', 'x')"
        );
        $hash = $this->plan([['setting' => 'report_recipient', 'value' => null]]);

        $this->applier()->apply($hash);

        self::assertNull((new SettingsRepository($this->pdo, $this->clock))->get('report_recipient'));
    }

    public function testRunsOnlyOnce(): void
    {
        $hash = $this->plan([['setting' => 'target_time', 'value' => '18:00']]);
        $this->applier()->apply($hash);

        $this->expectExceptionMessage("Der Plan {$hash} ist bereits ausgeführt.");

        $this->applier()->apply($hash);
    }

    public function testExpiresAfterSixtyMinutes(): void
    {
        $hash = $this->plan([['setting' => 'target_time', 'value' => '18:00']]);
        $this->clock->advance('+59 minutes 59 seconds');
        $this->applier()->apply($hash);

        $late = $this->plan([['setting' => 'target_time', 'value' => '19:00']]);
        $this->clock->advance('+60 minutes');

        $this->expectExceptionMessage("Der Plan {$late} ist abgelaufen. Bitte neu prüfen.");

        $this->applier()->apply($late);
    }

    public function testUnknownPlanIsRejected(): void
    {
        $this->expectExceptionMessage('Kein Plan 0000000000000000.');

        $this->applier()->apply('0000000000000000');
    }

    public function testChangedReadingStopsTheWholePlan(): void
    {
        MaintenancePlannerTest::reading($this->pdo, '2026-12-25', 15);
        $hash = $this->plan([
            ['setting' => 'target_time', 'value' => '18:00'],
            ['reading' => '2026-12-25', 'set' => ['current_tenths' => 18]],
        ]);
        $this->pdo->exec("UPDATE readings SET current_tenths = 16, version = 2");

        $this->assertNothingWritten($hash, '2026-12-25 hat sich seit dem Plan geändert.');
        self::assertSame(16, $this->row('2026-12-25')['current_tenths'] ?? null);
    }

    public function testReadingCreatedInTheMeantimeStopsThePlan(): void
    {
        $hash = $this->plan([['reading' => '2026-12-25', 'set' => ['current_tenths' => 18]]]);
        MaintenancePlannerTest::reading($this->pdo, '2026-12-25', 15);

        $this->assertNothingWritten($hash, '2026-12-25 hat sich seit dem Plan geändert.');
    }

    public function testReadingDeletedInTheMeantimeStopsThePlan(): void
    {
        MaintenancePlannerTest::reading($this->pdo, '2026-12-20', -5);
        $hash = $this->plan([['reading' => '2026-12-20', 'delete' => true]]);
        $this->pdo->exec('DELETE FROM readings');

        $this->assertNothingWritten($hash, '2026-12-20 hat sich seit dem Plan geändert.');
    }

    public function testChangedSettingStopsThePlan(): void
    {
        $hash = $this->plan([['setting' => 'target_time', 'value' => '18:00']]);
        $this->pdo->exec("INSERT INTO settings (key, value, updated_at) VALUES ('target_time', '19:00', 'x')");

        $this->assertNothingWritten($hash, 'target_time hat sich seit dem Plan geändert.');
    }

    public function testConcurrentRunWritesNothingTwice(): void
    {
        MaintenancePlannerTest::reading($this->pdo, '2026-12-25', 15);
        $hash = $this->plan([['reading' => '2026-12-25', 'set' => ['current_tenths' => 18]]]);
        $this->concurrentPlan = $hash;

        try {
            $this->applier()->apply($hash);
            self::fail('Ausnahme erwartet');
        } catch (MaintenanceException $exception) {
            self::assertSame("Der Plan {$hash} ist bereits ausgeführt.", $exception->getMessage());
        }
        self::assertSame(15, $this->row('2026-12-25')['current_tenths'] ?? null);
        self::assertSame([], $this->history());
        self::assertSame(['backup'], $this->events);
    }

    public function testFailedBackupWritesNothing(): void
    {
        $hash = $this->plan([['setting' => 'target_time', 'value' => '18:00']]);
        $this->backupFails = true;

        $this->assertNothingWritten($hash, 'Sicherung schlug fehl: Platte voll. Es wurde nichts geschrieben.');
        self::assertSame([], $this->events);
    }

    public function testRefusesDuringDeployment(): void
    {
        $hash = $this->plan([['setting' => 'target_time', 'value' => '18:00']]);
        mkdir($this->directory->path . '/' . UpdateLock::DIRECTORY);
        touch($this->directory->path . '/' . UpdateLock::DIRECTORY . '/' . UpdateLock::FILE);

        $this->assertNothingWritten($hash, 'Gerade läuft ein Deployment.');
        self::assertSame([], $this->events);
    }

    /**
     * @param non-empty-string $message
     */
    private function assertNothingWritten(string $hash, string $message): void
    {
        try {
            $this->applier()->apply($hash);
            self::fail('Ausnahme erwartet');
        } catch (MaintenanceException $exception) {
            self::assertStringStartsWith($message, $exception->getMessage());
        }
        self::assertNotSame('18:00', (new SettingsRepository($this->pdo, $this->clock))->get('target_time'));
        self::assertSame([], $this->history());
        self::assertNull((new MaintenancePlanRepository($this->pdo))->find($hash)['applied_at'] ?? null);
        self::assertNotContains("mail {$hash} Tippfehler 1", $this->events);
    }
}
