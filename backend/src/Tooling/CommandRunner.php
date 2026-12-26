<?php

declare(strict_types=1);

namespace Gradmesser\Tooling;

/**
 * Führt externe Befehle aus. Als Schnittstelle, damit Tests sie ersetzen können.
 */
interface CommandRunner
{
    /**
     * Führt den Befehl ohne Shell aus und liefert die Ausgabe.
     *
     * @param list<string> $command
     */
    public function capture(array $command): CommandResult;

    /**
     * Führt den Befehl aus und reicht seine Ausgabe direkt an das Terminal durch.
     *
     * @param list<string> $command
     * @return int Rückgabewert des Befehls
     */
    public function stream(array $command): int;
}
