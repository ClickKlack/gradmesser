<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Maintenance;

use Gradmesser\Backup\BackupCatalog;
use Gradmesser\Build\BuildInfo;
use Gradmesser\Deploy\UpdateLock;
use Gradmesser\Maintenance\LogTail;
use Gradmesser\Maintenance\MaintenanceReader;
use Gradmesser\Maintenance\ReadRequest;
use Gradmesser\Repository\MaintenanceReadRepository;
use Gradmesser\Tests\Support\TemporaryDirectory;
use Gradmesser\Tests\Support\TestDatabase;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class MaintenanceReaderTest extends TestCase
{
    private TemporaryDirectory $directory;
    private PDO $pdo;

    protected function setUp(): void
    {
        $this->directory = new TemporaryDirectory();
        $this->pdo = TestDatabase::create();
        $this->pdo->exec(
            "INSERT INTO readings (reading_date, year, month, slot, current_tenths, source, created_at, updated_at)
             VALUES ('2026-12-27', 2026, 12, 6, 15, 'app', '2026-12-27T16:00:00Z', '2026-12-27T16:00:00Z');
             INSERT INTO scheduled_tasks (name) VALUES ('report');
             INSERT INTO settings (key, value, updated_at) VALUES ('target_time', '17:00', '2026-12-27T16:00:00Z')"
        );
        $this->directory->write('gradmesser.log', "[2026-12-27T17:00:00.000000+01:00] gradmesser.INFO: Cron\n");
    }

    protected function tearDown(): void
    {
        $this->directory->remove();
    }

    private function reader(bool $updating = false): MaintenanceReader
    {
        if ($updating) {
            mkdir($this->directory->path . '/.deploy');
            touch($this->directory->path . '/.deploy/updating');
        }

        return new MaintenanceReader(
            new MaintenanceReadRepository($this->pdo),
            new LogTail($this->directory->path . '/gradmesser.log'),
            BuildInfo::fromArray(['version' => '0.10.0', 'build_date' => '2026-12-28', 'commit' => 'abc1234']),
            UpdateLock::inProject($this->directory->path),
            static fn (): array => ['0006_next'],
            new BackupCatalog($this->directory->path),
        );
    }

    public function testStatusSummarizesTheServer(): void
    {
        self::assertSame([
            'version' => '0.10.0',
            'commit' => 'abc1234',
            'build_date' => '2026-12-28',
            'updating' => true,
            'pending_migrations' => ['0006_next'],
            'readings' => 1,
            'first_reading' => '2026-12-27',
            'last_reading' => '2026-12-27',
        ], $this->reader(updating: true)->read(ReadRequest::fromArguments(['status'])));
    }

    /**
     * @return iterable<string, array{string, string, mixed}>
     */
    public static function resources(): iterable
    {
        yield 'readings' => ['readings', 'current_tenths', 15];
        yield 'tasks' => ['tasks', 'name', 'report'];
        yield 'settings' => ['settings', 'value', '17:00'];
    }

    #[DataProvider('resources')]
    public function testEachResourceComesFromItsTable(string $resource, string $column, mixed $expected): void
    {
        $rows = $this->reader()->read(ReadRequest::fromArguments([$resource]));

        self::assertIsArray($rows[0]);
        self::assertSame($expected, $rows[0][$column]);
    }

    public function testEmptyResourcesAndLogs(): void
    {
        $reader = $this->reader();

        foreach (['history', 'deliveries', 'reminders'] as $resource) {
            self::assertSame([], $reader->read(ReadRequest::fromArguments([$resource])));
        }
        self::assertSame(
            ['[2026-12-27T17:00:00.000000+01:00] gradmesser.INFO: Cron'],
            $reader->read(ReadRequest::fromArguments(['logs'])),
        );
    }

    public function testListsBackupsOfTheBackupDirectory(): void
    {
        $this->directory->write('gradmesser-2026-12-27.sqlite', 'x');
        touch($this->directory->path . '/gradmesser-2026-12-27.sqlite', (int) strtotime('2026-12-27T02:00:00Z'));

        self::assertSame(
            [['name' => 'gradmesser-2026-12-27.sqlite', 'kind' => 'daily', 'size_bytes' => 1,
                'modified' => '2026-12-27T02:00:00Z']],
            $this->reader()->read(ReadRequest::fromArguments(['backups'])),
        );
    }
}
