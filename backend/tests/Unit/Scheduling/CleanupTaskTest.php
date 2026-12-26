<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Scheduling;

use DateTimeImmutable;
use Gradmesser\Auth\Role;
use Gradmesser\Backup\BackupService;
use Gradmesser\Config\Config;
use Gradmesser\Repository\PairingCodeRepository;
use Gradmesser\Repository\RateLimitRepository;
use Gradmesser\Scheduling\CleanupTask;
use Gradmesser\Scheduling\TaskState;
use Gradmesser\Tests\Support\FixedClock;
use Gradmesser\Tests\Support\Sql;
use Gradmesser\Tests\Support\TemporaryDirectory;
use Gradmesser\Tests\Support\TestDatabase;
use PDO;
use PHPUnit\Framework\TestCase;

final class CleanupTaskTest extends TestCase
{
    private TemporaryDirectory $directory;
    private PDO $pdo;

    protected function setUp(): void
    {
        $this->directory = new TemporaryDirectory();
        $this->pdo = TestDatabase::create();
        $this->pdo->exec("INSERT INTO users (id, display_name, role, created_at, updated_at)
            VALUES (1, 'recorder', '" . Role::Recorder->value . "', '2026-01-01T00:00:00Z', '2026-01-01T00:00:00Z')");
    }

    protected function tearDown(): void
    {
        $this->directory->remove();
    }

    private function task(?string $backupPath): CleanupTask
    {
        $values = ['log_path' => '/l', 'database_path' => '/d.sqlite'];
        if ($backupPath !== null) {
            $values['backup_path'] = $backupPath;
        }

        return new CleanupTask(
            new PairingCodeRepository($this->pdo),
            new RateLimitRepository($this->pdo, FixedClock::at('2027-01-10T02:00:00Z')),
            new BackupService($this->pdo),
            Config::fromArray($values),
        );
    }

    private function code(string $expiresAt, ?string $usedAt): void
    {
        $this->pdo->prepare(
            'INSERT INTO pairing_codes (user_id, code_hash, created_at, expires_at, used_at, invalidated_at)
             VALUES (1, ?, ?, ?, ?, ?)'
        )->execute(['hash-' . $expiresAt, $expiresAt, $expiresAt, $usedAt, $usedAt === null ? $expiresAt : null]);
    }

    /**
     * @return list<string>
     */
    private function column(string $sql): array
    {
        return array_values(array_map('strval', Sql::query($this->pdo, $sql)->fetchAll(PDO::FETCH_COLUMN)));
    }

    public function testIsShortAndDueFromThreeOClock(): void
    {
        $task = $this->task(null);

        self::assertSame('cleanup', $task->name());
        self::assertFalse($task->isLong());
        $never = TaskState::never('cleanup');
        self::assertTrue($task->isDue($never, new DateTimeImmutable('2027-01-10T03:00:00+01:00')));
        self::assertFalse($task->isDue($never, new DateTimeImmutable('2027-01-10T02:00:00+01:00')));
    }

    public function testRemovesOldPairingCodesAndExpiredRateLimits(): void
    {
        $this->code('2026-12-11T01:59:59Z', '2026-12-11T01:00:00Z');
        $this->code('2026-12-11T02:00:00Z', null);
        $this->code('2027-01-09T00:00:00Z', null);
        $this->pdo->exec(
            "INSERT INTO rate_limits (id, state, expires_at) VALUES ('alt', 'x', 1799000000), ('neu', 'x', 1899000000)"
        );

        // 03:00 in Berlin ist 02:00 UTC, 30 Tage davor also der 11.12. um 02:00 UTC.
        $this->task(null)->run(new DateTimeImmutable('2027-01-10T03:00:00+01:00'));

        self::assertSame(
            ['2026-12-11T02:00:00Z', '2027-01-09T00:00:00Z'],
            $this->column('SELECT expires_at FROM pairing_codes ORDER BY expires_at'),
        );
        self::assertSame(['neu'], $this->column('SELECT id FROM rate_limits'));
    }

    public function testPrunesBackupsWhenConfigured(): void
    {
        for ($day = 1; $day <= 31; $day++) {
            $this->directory->write(sprintf('gradmesser-2027-03-%02d.sqlite', $day), '');
        }
        $this->directory->write('gradmesser-2026-01-15.sqlite', '');
        $this->directory->write('gradmesser-2026-01-20.sqlite', '');

        $this->task($this->directory->path)->run(new DateTimeImmutable('2027-04-01T03:00:00+02:00'));

        self::assertFileExists($this->directory->path . '/gradmesser-2026-01-15.sqlite');
        self::assertFileDoesNotExist($this->directory->path . '/gradmesser-2026-01-20.sqlite');
    }

    public function testMissingBackupDirectoryDoesNotFailCleanup(): void
    {
        $this->code('2026-01-01T00:00:00Z', null);

        $this->task($this->directory->path . '/fehlt')->run(new DateTimeImmutable('2027-01-10T03:00:00+01:00'));

        self::assertSame([], $this->column('SELECT expires_at FROM pairing_codes'));
    }
}
