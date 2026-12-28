<?php

declare(strict_types=1);

namespace Gradmesser\Cli;

use Closure;
use Gradmesser\Deploy\BackupFetcher;
use Gradmesser\Deploy\DeployException;

/**
 * Logik von bin/prod-backup (SPEC 13.8): holt eine Sicherung vom Server nach
 * local/prod-backups/, ohne Angabe die neueste. Ändert auf dem Server nichts.
 */
final class ProdBackupCommand
{
    public const USAGE = 'Aufruf: bin/prod-backup [<datei>]';

    /**
     * @param Closure(): BackupFetcher $fetcher erst bei Bedarf, weil es local/deploy.env liest
     * @param Closure(string): void $write
     */
    public function __construct(
        private readonly Closure $fetcher,
        private readonly Closure $write,
    ) {
    }

    /**
     * @param list<string> $arguments ohne Programmnamen
     */
    public function run(array $arguments): int
    {
        if (count($arguments) > 1 || str_starts_with($arguments[0] ?? '', '-')) {
            ($this->write)(self::USAGE . "\n");

            return 2;
        }
        try {
            $fetcher = ($this->fetcher)();
            $name = $arguments[0] ?? $fetcher->newest();
            if ($name === null) {
                ($this->write)("Auf dem Server liegt keine Sicherung.\n");

                return 1;
            }
            $copy = $fetcher->fetch($name);
        } catch (DeployException $exception) {
            ($this->write)('Abbruch: ' . $exception->getMessage() . "\n");

            return 1;
        }
        ($this->write)(($copy['fetched'] ? 'Geholt und geprüft: ' : 'Schon vorhanden und geprüft: ')
            . $copy['file'] . "\n");

        return 0;
    }
}
