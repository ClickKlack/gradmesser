<?php

declare(strict_types=1);

namespace Gradmesser\Scheduling;

use DateTimeImmutable;
use Gradmesser\Backup\BackupException;
use Gradmesser\Backup\BackupService;
use Gradmesser\Config\Config;

/** Datenbank sichern, täglich ab 03:00 (SPEC 9a). */
final class BackupTask implements ScheduledTask
{
    private readonly DailySchedule $schedule;

    public function __construct(
        private readonly BackupService $backups,
        private readonly Config $config,
    ) {
        $this->schedule = new DailySchedule('03:00');
    }

    public function name(): string
    {
        return 'backup';
    }

    public function isLong(): bool
    {
        return true;
    }

    public function isDue(TaskState $state, DateTimeImmutable $now): bool
    {
        return $this->schedule->isDue($state, $now);
    }

    public function run(DateTimeImmutable $now): void
    {
        $directory = $this->config->backupPath();
        if ($directory === null) {
            throw new BackupException('In der Konfiguration fehlt backup_path.');
        }
        $this->backups->create($directory, BackupService::dateOf($now));
    }
}
