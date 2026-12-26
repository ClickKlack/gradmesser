<?php

declare(strict_types=1);

namespace Gradmesser\Calendar;

use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Welche Stichtage sind offen (SPEC 5.1)?
 *
 * Überfällig sind offene Stichtage der letzten 30 Tage, der älteste zuerst.
 * Heute zählt nicht dazu, weil das Thermometer nur den aktuellen Stand zeigt
 * und der heutige Tag deshalb Vorrang hat.
 */
final class DueDates
{
    public const OVERDUE_DAYS = 30;

    /**
     * @param list<ReadingDate> $overdue
     */
    private function __construct(
        public readonly string $today,
        public readonly ?ReadingDate $dueToday,
        public readonly array $overdue,
        public readonly ReadingDate $next,
    ) {
    }

    /**
     * Erster Tag, ab dem offene Stichtage als überfällig gelten.
     */
    public static function windowStart(string $today): string
    {
        return self::parse($today)->modify('-' . self::OVERDUE_DAYS . ' days')->format('Y-m-d');
    }

    /**
     * @param list<string> $recordedDates Stichtage mit Ablesung, YYYY-MM-DD
     */
    public static function compute(string $today, array $recordedDates): self
    {
        $recorded = array_flip($recordedDates);
        $overdue = [];
        $candidate = ReadingDate::onOrAfter(self::windowStart($today));
        while ($candidate->toDateString() < $today) {
            if (!isset($recorded[$candidate->toDateString()])) {
                $overdue[] = $candidate;
            }
            $candidate = $candidate->next();
        }
        if ($candidate->toDateString() !== $today) {
            return new self($today, null, $overdue, $candidate);
        }
        $dueToday = isset($recorded[$today]) ? null : $candidate;

        return new self($today, $dueToday, $overdue, $candidate->next());
    }

    private static function parse(string $date): DateTimeImmutable
    {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
            throw new InvalidArgumentException('Ungültiges Datum: ' . $date);
        }

        return $parsed;
    }
}
