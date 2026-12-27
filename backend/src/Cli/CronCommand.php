<?php

declare(strict_types=1);

namespace Gradmesser\Cli;

use Closure;
use Gradmesser\Deploy\UpdateLock;
use Gradmesser\Scheduling\Scheduler;

/**
 * Logik von bin/cron.php: ein Lauf des gemeinsamen Crons mit kurzer Ausgabe.
 * Der Exit-Code zeigt dem Hoster einen Fehlschlag an, damit er mailen kann.
 */
final class CronCommand
{
    /**
     * @param Closure(string): void $write
     */
    public function __construct(
        private readonly Scheduler $scheduler,
        private readonly Closure $write,
        private readonly UpdateLock $lock,
    ) {
    }

    public function run(): int
    {
        // Während eines Deployments passen Code und Datenbank kurz nicht zusammen.
        if ($this->lock->isActive()) {
            ($this->write)("Übersprungen: Gradmesser wird gerade aktualisiert.\n");

            return 0;
        }
        $result = $this->scheduler->run();
        if ($result->skipped) {
            ($this->write)("Übersprungen: Ein anderer Lauf ist aktiv.\n");

            return 0;
        }
        foreach ($result->ran as $task) {
            ($this->write)("Erledigt: $task\n");
        }
        foreach ($result->failed as $task) {
            ($this->write)("Fehlgeschlagen: $task\n");
        }

        return $result->failed === [] ? 0 : 1;
    }
}
