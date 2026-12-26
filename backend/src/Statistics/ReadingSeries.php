<?php

declare(strict_types=1);

namespace Gradmesser\Statistics;

/**
 * Auswahl von Ablesungen, über die eine Kennzahl gebildet wird.
 */
final readonly class ReadingSeries
{
    /**
     * @param list<SlotReading> $readings nach Stichtag sortiert
     */
    public function __construct(public array $readings)
    {
    }

    /** Derselbe Stichtag über alle Jahre. */
    public function forSlot(int $month, int $slot): self
    {
        return $this->filter(static fn (SlotReading $r): bool => $r->month === $month && $r->slot === $slot);
    }

    public function forMonth(int $year, int $month): self
    {
        return $this->filter(static fn (SlotReading $r): bool => $r->year === $year && $r->month === $month);
    }

    /** Derselbe Monat in allen Jahren, etwa alle Julis. */
    public function forCalendarMonth(int $month): self
    {
        return $this->filter(static fn (SlotReading $r): bool => $r->month === $month);
    }

    public function forYear(int $year): self
    {
        return $this->filter(static fn (SlotReading $r): bool => $r->year === $year);
    }

    public function forYears(int $from, int $to): self
    {
        return $this->filter(static fn (SlotReading $r): bool => $r->year >= $from && $r->year <= $to);
    }

    public function forReferencePeriod(ReferencePeriod $period): self
    {
        return $this->forYears($period->startYear, $period->endYear);
    }

    /**
     * Vorhandene Werte einer Messgröße. Fehlende Werte zählen nicht, auch nicht als 0.
     *
     * @param 'current'|'min'|'max' $field
     * @return list<int>
     */
    public function values(string $field): array
    {
        $values = [];
        foreach ($this->readings as $reading) {
            $value = $reading->values->get($field);
            if ($value !== null) {
                $values[] = $value;
            }
        }

        return $values;
    }

    /**
     * @param 'current'|'min'|'max' $field
     */
    public function summary(string $field): FieldSummary
    {
        return FieldSummary::of($this->values($field));
    }

    /**
     * @param \Closure(SlotReading): bool $keep
     */
    private function filter(\Closure $keep): self
    {
        return new self(array_values(array_filter($this->readings, $keep)));
    }
}
