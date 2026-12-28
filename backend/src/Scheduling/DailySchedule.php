<?php

declare(strict_types=1);

namespace Gradmesser\Scheduling;

use DateTimeImmutable;
use DateTimeZone;
use Gradmesser\Bootstrap;

/**
 * Fälligkeit einer „ab“-Aufgabe (SPEC 9a): täglich ab einer Uhrzeit in Ortszeit,
 * bis sie an diesem Tag Erfolg hatte. Nach einem Fehler frühestens nach einer
 * Stunde erneut, höchstens dreimal am Tag.
 */
final readonly class DailySchedule
{
    /**
     * Eine Stunde mit 5 Minuten Spielraum: Der Fehlschlag wird erst nach der
     * Laufzeit gespeichert, der stündliche Ersatz-Cron startet aber pünktlich.
     * Ohne Spielraum käme der zweite Versuch erst nach zwei Stunden.
     */
    public const RETRY_AFTER_SECONDS = 3300;

    public function __construct(
        private string $startTime,
        private int $maxFailuresPerDay = 3,
    ) {
    }

    public function isDue(TaskState $state, DateTimeImmutable $now): bool
    {
        $local = $now->setTimezone(new DateTimeZone(Bootstrap::TIMEZONE));
        if ($local->format('H:i') < $this->startTime) {
            return false;
        }
        $today = $local->format('Y-m-d');
        if ($state->lastSuccessAt !== null && self::localDate($state->lastSuccessAt) === $today) {
            return false;
        }

        return $this->allowsAttempt($state, $now);
    }

    /**
     * Nach einem Fehler frühestens nach einer Stunde, höchstens so oft am Tag wie
     * erlaubt. Gilt auch für Aufgaben, die außer der Reihe nachgeholt werden.
     */
    public function allowsAttempt(TaskState $state, DateTimeImmutable $now): bool
    {
        if (self::failuresOn($state, self::localDate($now)) >= $this->maxFailuresPerDay) {
            return false;
        }

        return $state->lastFailureAt === null
            || $now->getTimestamp() - $state->lastFailureAt->getTimestamp() >= self::RETRY_AFTER_SECONDS;
    }

    /** Fehlschläge am Tag $today; ältere zählen nicht mehr. */
    public static function failuresOn(TaskState $state, string $today): int
    {
        return $state->lastFailureAt !== null && self::localDate($state->lastFailureAt) === $today
            ? $state->failuresToday
            : 0;
    }

    public static function localDate(DateTimeImmutable $time): string
    {
        return $time->setTimezone(new DateTimeZone(Bootstrap::TIMEZONE))->format('Y-m-d');
    }
}
