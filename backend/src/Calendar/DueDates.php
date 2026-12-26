<?php

declare(strict_types=1);

namespace Gradmesser\Calendar;

use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Was ist für den Startbildschirm offen (SPEC 5.1)?
 *
 * Eine Ablesung heute gehört zu dem Stichtag, in dessen Zeitfenster heute liegt.
 * Ältere offene Stichtage der letzten 30 Tage sind verpasst: Sie lassen sich nur
 * noch vom Zettel nachtragen, mit einem Zeitpunkt in ihrem eigenen Fenster.
 */
final class DueDates
{
    public const MISSED_DAYS = 30;
    public const TODAY = 'today';
    public const LATE = 'late';
    public const EARLY = 'early';

    /**
     * @param list<ReadingDate> $missed
     */
    private function __construct(
        public readonly string $today,
        public readonly ReadingDate $current,
        public readonly bool $currentOpen,
        public readonly array $missed,
    ) {
    }

    /**
     * Erster Tag, ab dem offene Stichtage noch als verpasst genannt werden.
     */
    public static function windowStart(string $today): string
    {
        return self::parse($today)->modify('-' . self::MISSED_DAYS . ' days')->format('Y-m-d');
    }

    /**
     * @param list<string> $recordedDates Stichtage mit Ablesung, YYYY-MM-DD
     */
    public static function compute(string $today, array $recordedDates): self
    {
        self::parse($today);
        $recorded = array_flip($recordedDates);
        $current = ReadingDate::forReadDay($today);
        $missed = [];
        $candidate = ReadingDate::onOrAfter(self::windowStart($today));
        while ($candidate->compare($current) < 0) {
            if (!isset($recorded[$candidate->toDateString()])) {
                $missed[] = $candidate;
            }
            $candidate = $candidate->next();
        }

        return new self($today, $current, !isset($recorded[$current->toDateString()]), $missed);
    }

    /**
     * Lage des aktuellen Stichtags zu heute: Stichtag, danach oder davor.
     */
    public function state(): string
    {
        $date = $this->current->toDateString();
        if ($date === $this->today) {
            return self::TODAY;
        }

        return $date < $this->today ? self::LATE : self::EARLY;
    }

    /**
     * Nächste Ablesung für „Alles eingetragen“.
     */
    public function next(): ReadingDate
    {
        return $this->currentOpen ? $this->current : $this->current->next();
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
