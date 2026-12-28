<?php

declare(strict_types=1);

namespace Gradmesser\Cli;

use Closure;
use Gradmesser\Deploy\DeployException;
use Gradmesser\Deploy\RemoteShell;
use JsonException;

/**
 * Logik von bin/prod-write (SPEC 13.8): führt genau einen geprüften Plan aus. Die
 * Freigabe holt die KI vorher im Gespräch ein; alle Grenzen prüft der Server.
 */
final class ProdWriteCommand
{
    public const USAGE = 'Aufruf: bin/prod-write <prüfsumme>';

    /**
     * @param Closure(): RemoteShell $remote erst bei Bedarf, weil es local/deploy.env liest
     * @param Closure(string): void $write
     */
    public function __construct(
        private readonly Closure $remote,
        private readonly Closure $write,
    ) {
    }

    /**
     * @param list<string> $arguments ohne Programmnamen
     */
    public function run(array $arguments): int
    {
        if (count($arguments) !== 1 || preg_match(MaintenanceCommand::HASH_PATTERN, $arguments[0]) !== 1) {
            ($this->write)(self::USAGE . "\n");

            return 2;
        }
        $hash = $arguments[0];
        try {
            $answer = json_decode(($this->remote)()->maintenance(['apply', $hash]), true, 512, JSON_THROW_ON_ERROR);
        } catch (DeployException $exception) {
            ($this->write)('Abbruch: ' . $exception->getMessage() . "\n"
                . "Zustand mit bin/prod-read prüfen, nicht blind wiederholen.\n");

            return 1;
        } catch (JsonException) {
            ($this->write)("Abbruch: Der Server hat kein gültiges JSON geliefert.\n"
                . "Zustand mit bin/prod-read prüfen, nicht blind wiederholen.\n");

            return 1;
        }
        $applied = is_array($answer) && is_array($answer['applied'] ?? null) ? $answer['applied'] : [];
        $count = is_int($applied['changes'] ?? null) ? $applied['changes'] : 0;
        $backup = is_string($applied['backup'] ?? null) ? $applied['backup'] : '?';
        ($this->write)("Plan {$hash} ausgeführt: {$count} Änderungen.\n"
            . "Sicherung vorher: {$backup}\n"
            . "Rückgängig machen: bin/prod-plan --revert {$hash}\n");

        return 0;
    }
}
