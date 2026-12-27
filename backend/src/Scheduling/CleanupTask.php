<?php

declare(strict_types=1);

namespace Gradmesser\Scheduling;

use DateInterval;
use DateTimeImmutable;
use Gradmesser\Backup\BackupService;
use Gradmesser\Config\Config;
use Gradmesser\Repository\PairingCodeRepository;
use Gradmesser\Repository\RateLimitRepository;

/**
 * Aufräumen, täglich ab 03:00 (SPEC 9a): alte Kopplungscodes, abgelaufene
 * Zähler der Versuchsbegrenzung und Sicherungen außerhalb der Aufbewahrung.
 */
final class CleanupTask implements ScheduledTask
{
    /** Codes bleiben noch eine Weile, damit der Admin ihren Ausgang sieht. */
    private const PAIRING_CODE_DAYS = 30;
    private readonly DailySchedule $schedule;

    public function __construct(
        private readonly PairingCodeRepository $pairingCodes,
        private readonly RateLimitRepository $rateLimits,
        private readonly BackupService $backups,
        private readonly Config $config,
    ) {
        $this->schedule = new DailySchedule('03:00');
    }

    public function name(): string
    {
        return 'cleanup';
    }

    public function isLong(): bool
    {
        return false;
    }

    public function isDue(TaskState $state, DateTimeImmutable $now): bool
    {
        return $this->schedule->isDue($state, $now);
    }

    public function run(DateTimeImmutable $now): void
    {
        $this->pairingCodes->deleteExpiredBefore($now->sub(new DateInterval('P' . self::PAIRING_CODE_DAYS . 'D')));
        $this->rateLimits->deleteExpired($now);
        // Fehlt der Ordner, meldet schon die Sicherung den Fehler; hier gibt es nichts aufzuräumen.
        $directory = $this->config->backupPath();
        if ($directory !== null && is_dir($directory)) {
            $this->backups->prune($directory);
        }
    }
}
