<?php

declare(strict_types=1);

namespace Gradmesser\Scheduling;

use DateTimeImmutable;
use Gradmesser\Reminders\ReminderService;
use RuntimeException;

/**
 * Erinnerungen senden (SPEC 9a): läuft immer zuerst und in jedem Lauf, solange
 * ein Fenster offen ist. Die Regeln für Wiederholungen täglicher Aufgaben
 * gelten hier nicht: Ein Fehlschlag wird im nächsten Lauf erneut versucht.
 */
final class ReminderTask implements ScheduledTask
{
    public function __construct(private readonly ReminderService $reminders)
    {
    }

    public function name(): string
    {
        return 'reminders';
    }

    public function isLong(): bool
    {
        return false;
    }

    public function isDue(TaskState $state, DateTimeImmutable $now): bool
    {
        return $this->reminders->due($now) !== [];
    }

    public function run(DateTimeImmutable $now): void
    {
        $result = $this->reminders->run($now);
        // Als Fehler melden, damit der Admin ihn sieht; die übrigen Geräte sind trotzdem bedient.
        if ($result->failures !== []) {
            throw new RuntimeException(implode('; ', $result->failures));
        }
    }
}
