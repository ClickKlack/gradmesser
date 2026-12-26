<?php

declare(strict_types=1);

namespace Gradmesser\Calendar;

use DateTimeImmutable;
use InvalidArgumentException;

/**
 * Ein Stichtag: 5., 10., 15., 20., 25. oder Letzter eines Monats (SPEC 1 und 4).
 *
 * Vergleiche über Jahre laufen immer über (month, slot). Slot 6 ist im Februar
 * der 28. oder in Schaltjahren der 29.
 */
final class ReadingDate
{
    /** Tag im Monat für die Slots 1 bis 5. Slot 6 ist der Monatsletzte. */
    public const SLOT_DAYS = [1 => 5, 2 => 10, 3 => 15, 4 => 20, 5 => 25];
    public const LAST_SLOT = 6;

    private function __construct(
        public readonly int $year,
        public readonly int $month,
        public readonly int $slot,
    ) {
    }

    public static function fromSlot(int $year, int $month, int $slot): self
    {
        if ($year < 1000 || $year > 9999) {
            throw new InvalidArgumentException('Ungültiges Jahr: ' . $year);
        }
        if ($month < 1 || $month > 12) {
            throw new InvalidArgumentException('Ungültiger Monat: ' . $month);
        }
        if ($slot < 1 || $slot > self::LAST_SLOT) {
            throw new InvalidArgumentException('Ungültiger Slot: ' . $slot);
        }

        return new self($year, $month, $slot);
    }

    public static function fromDate(string $date): self
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $matches) !== 1) {
            throw new InvalidArgumentException('Ungültiges Datum: ' . $date);
        }
        [$year, $month, $day] = [(int) $matches[1], (int) $matches[2], (int) $matches[3]];
        if (!checkdate($month, $day, $year)) {
            throw new InvalidArgumentException('Ungültiges Datum: ' . $date);
        }
        $slot = self::slotForDay($year, $month, $day);
        if ($slot === null) {
            throw new InvalidArgumentException('Kein Stichtag: ' . $date);
        }

        return self::fromSlot($year, $month, $slot);
    }

    /**
     * Der erste Stichtag am oder nach einem Datum (YYYY-MM-DD).
     */
    public static function onOrAfter(string $date): self
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $matches) !== 1) {
            throw new InvalidArgumentException('Ungültiges Datum: ' . $date);
        }
        [$year, $month, $day] = [(int) $matches[1], (int) $matches[2], (int) $matches[3]];
        if (!checkdate($month, $day, $year)) {
            throw new InvalidArgumentException('Ungültiges Datum: ' . $date);
        }
        $candidate = self::fromSlot($year, $month, 1);
        while ($candidate->toDateString() < $date) {
            $candidate = $candidate->next();
        }

        return $candidate;
    }

    /**
     * Slot für einen Tag oder null, wenn der Tag kein Stichtag ist.
     */
    public static function slotForDay(int $year, int $month, int $day): ?int
    {
        $slot = array_search($day, self::SLOT_DAYS, true);
        if ($slot !== false) {
            return $slot;
        }

        return $day === self::lastDayOfMonth($year, $month) ? self::LAST_SLOT : null;
    }

    public static function lastDayOfMonth(int $year, int $month): int
    {
        return (int) (new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month)))->format('t');
    }

    public function day(): int
    {
        return self::SLOT_DAYS[$this->slot] ?? self::lastDayOfMonth($this->year, $this->month);
    }

    public function toDateString(): string
    {
        return sprintf('%04d-%02d-%02d', $this->year, $this->month, $this->day());
    }

    /**
     * Alle Stichtage von $from bis $to einschließlich, in zeitlicher Reihenfolge.
     *
     * @return list<self>
     */
    public static function range(self $from, self $to): array
    {
        $dates = [];
        $current = $from;
        while ($current->compare($to) <= 0) {
            $dates[] = $current;
            $current = $current->next();
        }

        return $dates;
    }

    public function previous(): self
    {
        if ($this->slot > 1) {
            return new self($this->year, $this->month, $this->slot - 1);
        }

        return $this->month > 1
            ? new self($this->year, $this->month - 1, self::LAST_SLOT)
            : new self($this->year - 1, 12, self::LAST_SLOT);
    }

    /**
     * Erster Tag des Zeitfensters: der Tag nach der Mitte zum vorigen Stichtag.
     *
     * Eine Ablesung gehört zu dem Stichtag, dem ihr Tag am nächsten liegt. Der Tag
     * genau in der Mitte zählt zum früheren Stichtag, weil spätes Ablesen
     * wahrscheinlicher ist als frühes (SPEC 4).
     */
    public function windowStart(): string
    {
        $previous = self::dayNumber($this->previous()->toDateString());

        return self::fromDayNumber(intdiv($previous + self::dayNumber($this->toDateString()), 2) + 1);
    }

    /**
     * Letzter Tag des Zeitfensters: die Mitte zum nächsten Stichtag, einschließlich.
     */
    public function windowEnd(): string
    {
        $next = self::dayNumber($this->next()->toDateString());

        return self::fromDayNumber(intdiv(self::dayNumber($this->toDateString()) + $next, 2));
    }

    /**
     * Der Stichtag, zu dessen Zeitfenster ein Tag (YYYY-MM-DD) gehört.
     */
    public static function forReadDay(string $date): self
    {
        $candidate = self::onOrAfter($date);

        return $date >= $candidate->windowStart() ? $candidate : $candidate->previous();
    }

    private static function dayNumber(string $date): int
    {
        return intdiv((new DateTimeImmutable($date . 'T00:00:00Z'))->getTimestamp(), 86400);
    }

    private static function fromDayNumber(int $day): string
    {
        return (new DateTimeImmutable('@' . ($day * 86400)))->format('Y-m-d');
    }

    public function next(): self
    {
        if ($this->slot < self::LAST_SLOT) {
            return new self($this->year, $this->month, $this->slot + 1);
        }

        return $this->month < 12
            ? new self($this->year, $this->month + 1, 1)
            : new self($this->year + 1, 1, 1);
    }

    /**
     * Negativ, 0 oder positiv wie <=>.
     */
    public function compare(self $other): int
    {
        return [$this->year, $this->month, $this->slot] <=> [$other->year, $other->month, $other->slot];
    }
}
