<?php

declare(strict_types=1);

namespace Gradmesser\Reminders;

/** Ergebnis eines Laufs: Anzahl gesendeter und Gründe fehlgeschlagener Erinnerungen. */
final readonly class ReminderRunResult
{
    /**
     * @param list<string> $failures
     */
    public function __construct(
        public int $sent,
        public array $failures,
    ) {
    }
}
