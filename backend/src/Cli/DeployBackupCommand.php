<?php

declare(strict_types=1);

namespace Gradmesser\Cli;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use Gradmesser\Backup\BackupException;
use Gradmesser\Backup\BackupService;
use Gradmesser\Backup\RestoreService;
use Gradmesser\Bootstrap;
use Gradmesser\Clock\Clock;
use Gradmesser\Config\Config;
use Gradmesser\Deploy\UpdateLock;

/**
 * Logik von bin/deploy-backup, das bin/deploy per SSH aufruft (SPEC 13.7):
 * Sicherung vor dem Deployment anlegen, diese Sicherungen auflisten und beim
 * Rollback eine davon zurückspielen.
 */
final class DeployBackupCommand
{
    public const USAGE = 'Aufruf: bin/deploy-backup [--list | --restore <datei>]';

    /**
     * @param Closure(string): void $write
     */
    public function __construct(
        private readonly BackupService $backups,
        private readonly RestoreService $restorer,
        private readonly Config $config,
        private readonly UpdateLock $lock,
        private readonly Clock $clock,
        private readonly Closure $write,
    ) {
    }

    /**
     * @param list<string> $arguments ohne Programmnamen
     * @return int Exit-Code
     */
    public function run(array $arguments): int
    {
        $mode = match (true) {
            $arguments === [] => 'create',
            $arguments === ['--list'] => 'list',
            count($arguments) === 2 && $arguments[0] === '--restore' => 'restore',
            default => null,
        };
        if ($mode === null) {
            ($this->write)(self::USAGE . "\n");

            return 2;
        }
        $directory = $this->config->backupPath();
        if ($directory === null) {
            ($this->write)("In der Konfiguration fehlt backup_path.\n");

            return 1;
        }
        try {
            return match ($mode) {
                'create' => $this->create($directory),
                'list' => $this->list($directory),
                'restore' => $this->restore($directory, $arguments[1]),
            };
        } catch (BackupException $exception) {
            ($this->write)($exception->getMessage() . "\n");

            return 1;
        }
    }

    private function create(string $directory): int
    {
        ($this->write)(basename($this->backups->createBeforeDeploy($directory, $this->localNow())) . "\n");

        return 0;
    }

    private function list(string $directory): int
    {
        foreach (is_dir($directory) ? BackupService::deployBackups($directory) : [] as $file) {
            ($this->write)($file . "\n");
        }

        return 0;
    }

    /**
     * Nur im Aktualisierungsmodus: Was währenddessen eingetragen würde, ginge verloren.
     */
    private function restore(string $directory, string $file): int
    {
        if (!$this->lock->isActive()) {
            ($this->write)("Zurückspielen nur im Aktualisierungsmodus, also aus bin/deploy --rollback heraus.\n");

            return 1;
        }
        if (!is_dir($directory) || !in_array($file, BackupService::deployBackups($directory), true)) {
            ($this->write)("Keine Sicherung eines Deployments: {$file}\n");

            return 1;
        }
        $safety = $this->restorer->restore(
            rtrim($directory, '/') . '/' . $file,
            $this->config->databasePath(),
            $directory,
            $this->localNow(),
        );
        ($this->write)("Zurückgespielt: {$file}. Voriger Stand: " . basename($safety) . "\n");

        return 0;
    }

    private function localNow(): DateTimeImmutable
    {
        return $this->clock->now()->setTimezone(new DateTimeZone(Bootstrap::TIMEZONE));
    }
}
