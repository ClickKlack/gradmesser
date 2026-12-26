<?php

declare(strict_types=1);

namespace Gradmesser\Scheduling;

use DateTimeImmutable;

/**
 * Eine Aufgabe des gemeinsamen Crons (SPEC 9a). Neue geplante Funktionen kommen
 * als weitere Aufgabe hinzu, nie als weiterer Cron-Eintrag.
 */
interface ScheduledTask
{
    /** Eindeutiger Name, zugleich Schlüssel in scheduled_tasks. */
    public function name(): string;

    /** Lange Aufgaben laufen höchstens eine pro Lauf, damit jeder Lauf kurz bleibt. */
    public function isLong(): bool;

    /** @param DateTimeImmutable $now Ortszeit Europe/Berlin */
    public function isDue(TaskState $state, DateTimeImmutable $now): bool;

    /** Wirft bei einem Fehler; der Cron hält ihn fest und macht mit der nächsten weiter. */
    public function run(DateTimeImmutable $now): void;
}
