<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Backup;

use DateTimeImmutable;
use Gradmesser\Backup\BackupException;
use Gradmesser\Backup\BackupService;
use Gradmesser\Tests\Support\Sql;
use Gradmesser\Tests\Support\TemporaryDirectory;
use Gradmesser\Tests\Support\TestDatabase;
use PDO;
use PHPUnit\Framework\TestCase;

final class BackupServiceTest extends TestCase
{
    private TemporaryDirectory $directory;
    private PDO $pdo;
    private BackupService $backups;

    protected function setUp(): void
    {
        $this->directory = new TemporaryDirectory();
        $this->pdo = TestDatabase::create();
        $this->backups = new BackupService($this->pdo);
    }

    protected function tearDown(): void
    {
        $this->directory->remove();
    }

    public function testCreatesVerifiedCopyNamedByDate(): void
    {
        $this->pdo->exec("INSERT INTO scheduled_tasks (name) VALUES ('marker')");

        $file = $this->backups->create($this->directory->path, '2027-01-10');

        self::assertSame($this->directory->path . '/gradmesser-2027-01-10.sqlite', $file);
        $copy = new PDO('sqlite:' . $file);
        self::assertSame('marker', Sql::query($copy, 'SELECT name FROM scheduled_tasks')->fetchColumn());
        self::assertSame(['gradmesser-2027-01-10.sqlite'], $this->files());
    }

    public function testDeployBackupHasOwnNameAndSurvivesPruning(): void
    {
        $file = $this->backups->createBeforeDeploy(
            $this->directory->path,
            new DateTimeImmutable('2027-01-10 21:05:09'),
        );

        self::assertSame($this->directory->path . '/gradmesser-deploy-2027-01-10-210509.sqlite', $file);
        BackupService::verify($file);
        self::assertSame([], $this->backups->prune($this->directory->path));
        self::assertSame(['gradmesser-deploy-2027-01-10-210509.sqlite'], $this->files());
    }

    public function testMaintenanceBackupHasOwnNameAndSurvivesPruning(): void
    {
        $file = $this->backups->createBeforeMaintenance(
            $this->directory->path,
            new DateTimeImmutable('2027-01-10 21:05:09'),
        );

        self::assertSame($this->directory->path . '/gradmesser-maintenance-2027-01-10-210509.sqlite', $file);
        BackupService::verify($file);
        self::assertSame([], $this->backups->prune($this->directory->path));
        self::assertSame([], BackupService::deployBackups($this->directory->path));
    }

    public function testSecondRunOnSameDayReplacesFile(): void
    {
        $this->backups->create($this->directory->path, '2027-01-10');
        $this->pdo->exec("INSERT INTO scheduled_tasks (name) VALUES ('later')");

        $file = $this->backups->create($this->directory->path . '/', '2027-01-10');

        $copy = new PDO('sqlite:' . $file);
        self::assertSame('later', Sql::query($copy, 'SELECT name FROM scheduled_tasks')->fetchColumn());
        self::assertSame(['gradmesser-2027-01-10.sqlite'], $this->files());
    }

    public function testLeftoverTemporaryFileIsReplaced(): void
    {
        $this->directory->write('gradmesser-2027-01-10.sqlite.tmp', 'halb geschrieben');

        $this->backups->create($this->directory->path, '2027-01-10');

        self::assertSame(['gradmesser-2027-01-10.sqlite'], $this->files());
    }

    public function testMissingDirectoryIsReported(): void
    {
        $this->expectException(BackupException::class);
        $this->expectExceptionMessage('Ordner für Sicherungen fehlt');

        $this->backups->create($this->directory->path . '/fehlt', '2027-01-10');
    }

    public function testDatabaseErrorLeavesNoFile(): void
    {
        $empty = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $broken = new BackupService($empty);

        try {
            $broken->create($this->directory->path, '2027-01-10');
            self::fail('Fehler erwartet');
        } catch (BackupException $exception) {
            // Eine leere Datenbank ist keine Gradmesser-Sicherung.
            self::assertStringContainsString('keine Gradmesser-Datenbank', $exception->getMessage());
        }
        self::assertSame([], $this->files());
    }

    public function testSqlErrorIsWrapped(): void
    {
        $this->directory->write('gradmesser-2027-01-10.sqlite.tmp/blocker', 'x');

        $this->expectException(BackupException::class);
        $this->expectExceptionMessage('Sicherung fehlgeschlagen');

        $this->backups->create($this->directory->path, '2027-01-10');
    }

    public function testUnwritableTargetIsReportedAndLeavesNoTemporaryFile(): void
    {
        $this->directory->write('gradmesser-2027-01-10.sqlite/blocker', 'x');

        try {
            $this->backups->create($this->directory->path, '2027-01-10');
            self::fail('Fehler erwartet');
        } catch (BackupException $exception) {
            self::assertStringContainsString('ließ sich nicht ablegen', $exception->getMessage());
        }
        self::assertFileDoesNotExist($this->directory->path . '/gradmesser-2027-01-10.sqlite.tmp');
    }

    public function testVerifyRejectsMissingAndBrokenFiles(): void
    {
        foreach (['fehlt.sqlite' => null, 'kaputt.sqlite' => 'keine Datenbank'] as $name => $content) {
            $file = $content === null ? $this->directory->path . '/' . $name : $this->directory->write($name, $content);
            try {
                BackupService::verify($file);
                self::fail('Fehler erwartet für ' . $name);
            } catch (BackupException $exception) {
                self::assertStringContainsString($name, $exception->getMessage());
            }
        }
    }

    public function testPruneKeepsThirtyDaysAndFirstOfTwelveMonths(): void
    {
        // Ein Stand je Tag vom 1.1.2025 bis 10.1.2027, also über zwei Jahreswechsel.
        $day = new DateTimeImmutable('2025-01-01');
        while ($day <= new DateTimeImmutable('2027-01-10')) {
            $this->directory->write('gradmesser-' . $day->format('Y-m-d') . '.sqlite', '');
            $day = $day->modify('+1 day');
        }
        $this->directory->write('notizen.txt', 'bleibt');
        $this->directory->write('before-restore-2026-05-01T120000.sqlite', 'bleibt');

        $deleted = $this->backups->prune($this->directory->path);

        $kept = array_values(array_filter(
            $this->files(),
            static fn (string $f): bool => str_starts_with($f, 'gradmesser-'),
        ));
        $expectedMonthly = [];
        for ($month = 2; $month <= 12; $month++) {
            $expectedMonthly[] = sprintf('gradmesser-2026-%02d-01.sqlite', $month);
        }
        $expectedDaily = [];
        $last = new DateTimeImmutable('2027-01-10');
        for ($d = new DateTimeImmutable('2026-12-12'); $d <= $last; $d = $d->modify('+1 day')) {
            $expectedDaily[] = 'gradmesser-' . $d->format('Y-m-d') . '.sqlite';
        }
        // Der 1.1.2027 zählt als Tages- und als Monatsstand, deshalb 41 statt 42.
        self::assertSame(array_values(array_unique([...$expectedMonthly, ...$expectedDaily])), $kept);
        self::assertCount(41, $kept);
        self::assertContains('notizen.txt', $this->files());
        self::assertContains('before-restore-2026-05-01T120000.sqlite', $this->files());
        self::assertContains('gradmesser-2025-01-01.sqlite', $deleted);
        self::assertNotContains('gradmesser-2026-02-01.sqlite', $deleted);
    }

    public function testPruneWithFewFilesKeepsAll(): void
    {
        $this->directory->write('gradmesser-2027-01-09.sqlite', '');
        $this->directory->write('gradmesser-2027-01-10.sqlite', '');

        self::assertSame([], $this->backups->prune($this->directory->path));
        self::assertCount(2, $this->files());
    }

    public function testMonthlyKeepsEarliestEvenWithGaps(): void
    {
        // Lückenhafter Monat: Der erste vorhandene Stand ist der 17.
        for ($d = 1; $d <= 31; $d++) {
            $this->directory->write(sprintf('gradmesser-2027-03-%02d.sqlite', $d), '');
        }
        $this->directory->write('gradmesser-2026-02-17.sqlite', '');
        $this->directory->write('gradmesser-2026-02-20.sqlite', '');

        $this->backups->prune($this->directory->path);

        self::assertContains('gradmesser-2026-02-17.sqlite', $this->files());
        self::assertNotContains('gradmesser-2026-02-20.sqlite', $this->files());
    }

    public function testDateOfUsesLocalDay(): void
    {
        self::assertSame('2027-02-28', BackupService::dateOf(new DateTimeImmutable('2027-02-28T23:59:00')));
    }

    /**
     * @return list<string>
     */
    private function files(): array
    {
        return array_values(array_diff(scandir($this->directory->path) ?: [], ['.', '..']));
    }

    public function testKnowsTheKindOfEveryBackupName(): void
    {
        self::assertSame('daily', BackupService::kindOf('gradmesser-2024-02-29.sqlite'));
        self::assertSame('deploy', BackupService::kindOf('gradmesser-deploy-2026-12-28-185431.sqlite'));
        self::assertSame('maintenance', BackupService::kindOf('gradmesser-maintenance-2026-12-28-182936.sqlite'));
        foreach (
            ['gradmesser.sqlite', '../gradmesser-2024-02-29.sqlite', 'gradmesser-2024-02-29.sqlite.tmp',
            'gradmesser-deploy-2026-12-28.sqlite', 'config.php'] as $other
        ) {
            self::assertNull(BackupService::kindOf($other), $other);
        }
    }
}
