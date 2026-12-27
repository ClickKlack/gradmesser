<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Scheduling;

use DateTimeImmutable;
use Gradmesser\Backup\BackupException;
use Gradmesser\Backup\BackupService;
use Gradmesser\Config\Config;
use Gradmesser\Scheduling\BackupTask;
use Gradmesser\Scheduling\TaskState;
use Gradmesser\Tests\Support\TemporaryDirectory;
use Gradmesser\Tests\Support\TestDatabase;
use PHPUnit\Framework\TestCase;

final class BackupTaskTest extends TestCase
{
    private TemporaryDirectory $directory;

    protected function setUp(): void
    {
        $this->directory = new TemporaryDirectory();
    }

    protected function tearDown(): void
    {
        $this->directory->remove();
    }

    private function task(?string $path): BackupTask
    {
        $values = ['log_path' => '/l', 'database_path' => '/d.sqlite'];
        if ($path !== null) {
            $values['backup_path'] = $path;
        }

        return new BackupTask(new BackupService(TestDatabase::create()), Config::fromArray($values));
    }

    public function testIsLongAndDueFromThreeOClock(): void
    {
        $task = $this->task($this->directory->path);

        self::assertSame('backup', $task->name());
        self::assertTrue($task->isLong());
        self::assertFalse($task->isDue(TaskState::never('backup'), new DateTimeImmutable('2027-01-10T02:59:00+01:00')));
        self::assertTrue($task->isDue(TaskState::never('backup'), new DateTimeImmutable('2027-01-10T03:00:00+01:00')));
    }

    public function testWritesBackupForLocalDay(): void
    {
        $this->task($this->directory->path)->run(new DateTimeImmutable('2027-02-28T03:00:00+01:00'));

        self::assertFileExists($this->directory->path . '/gradmesser-2027-02-28.sqlite');
    }

    public function testMissingConfigurationFailsWithClearMessage(): void
    {
        $this->expectException(BackupException::class);
        $this->expectExceptionMessage('backup_path');

        $this->task(null)->run(new DateTimeImmutable('2027-01-10T03:00:00+01:00'));
    }
}
