<?php

declare(strict_types=1);

namespace Gradmesser\Cli;

use Closure;
use DateTimeZone;
use Gradmesser\Backup\BackupException;
use Gradmesser\Backup\RestoreService;
use Gradmesser\Bootstrap;
use Gradmesser\Clock\Clock;
use Gradmesser\Config\Config;

/**
 * Logik von bin/restore: zeigt zuerst, was passiert, und schreibt erst mit --yes.
 */
final class RestoreCommand
{
    public const USAGE = 'Aufruf: bin/restore <sicherung.sqlite> [--yes]';

    /**
     * @param Closure(string): void $write
     */
    public function __construct(
        private readonly RestoreService $restore,
        private readonly Config $config,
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
        $confirmed = in_array('--yes', $arguments, true);
        $files = array_values(array_filter($arguments, static fn (string $a): bool => $a !== '--yes'));
        if (count($files) !== 1 || str_starts_with($files[0], '-')) {
            ($this->write)(self::USAGE . "\n");

            return 2;
        }
        $directory = $this->config->backupPath();
        if ($directory === null) {
            ($this->write)("In der Konfiguration fehlt backup_path.\n");

            return 1;
        }
        ($this->write)("Sicherung:  {$files[0]}\n");
        ($this->write)("Datenbank:  {$this->config->databasePath()}\n");
        ($this->write)("Der aktuelle Stand wird vorher in $directory abgelegt.\n");
        if (!$confirmed) {
            ($this->write)("Nichts geändert. Zum Ausführen mit --yes aufrufen.\n");

            return 0;
        }
        try {
            $safety = $this->restore->restore(
                $files[0],
                $this->config->databasePath(),
                $directory,
                $this->clock->now()->setTimezone(new DateTimeZone(Bootstrap::TIMEZONE)),
            );
        } catch (BackupException $exception) {
            ($this->write)('Rücksicherung fehlgeschlagen: ' . $exception->getMessage() . "\n");

            return 1;
        }
        ($this->write)("Zurückgespielt. Voriger Stand: $safety\n");

        return 0;
    }
}
