<?php

declare(strict_types=1);

namespace Gradmesser\Statistics;

use Gradmesser\Calendar\ReadingDate;

/**
 * Ein Monat mit seinen sechs Stichtagen für die Ansicht A2 (SPEC 7.3): Werte,
 * Kennzahlen und Vergleich mit Vorjahr und Referenzzeitraum.
 */
final class MonthStatistics
{
    private const SLOTS = 6;

    /**
     * @param string $today Tag in Ortszeit, für „läuft noch“
     * @return array<string, mixed>
     */
    public static function build(
        int $year,
        int $month,
        ReadingSeries $all,
        ReferencePeriod $period,
        Completeness $completeness,
        string $today,
    ): array {
        $own = $all->forMonth($year, $month);
        $previous = $all->forMonth($year - 1, $month);
        $reference = $all->forReferencePeriod($period);
        $referenceMonth = new ReadingSeries(array_values(array_filter(
            $reference->readings,
            static fn (SlotReading $reading): bool => $reading->month === $month,
        )));
        $anomaly = Anomaly::from($all, $period);
        $last = ReadingDate::fromSlot($year, $month, self::SLOTS)->toDateString();

        $summary = [];
        foreach (Fields::ALL as $field) {
            $fieldSummary = $own->summary($field);
            $summary[$field] = [
                ...$fieldSummary->toArray(),
                'reliable' => $completeness->isMonthReliable($fieldSummary->n),
                'anomaly_tenths' => $anomaly->meanAnomaly($own, $field),
                'previous_year' => $previous->summary($field)->toArray(),
                'reference' => $referenceMonth->summary($field)->toArray(),
            ];
        }

        return [
            'year' => $year,
            'month' => $month,
            'running' => $last >= $today,
            'reference_period' => ['start_year' => $period->startYear, 'end_year' => $period->endYear],
            'slots' => self::slots($year, $month, $own, $previous, $anomaly),
            'summary' => $summary,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function slots(
        int $year,
        int $month,
        ReadingSeries $own,
        ReadingSeries $previous,
        Anomaly $anomaly,
    ): array {
        $ownBySlot = self::bySlot($own);
        $previousBySlot = self::bySlot($previous);
        $slots = [];
        for ($slot = 1; $slot <= self::SLOTS; $slot++) {
            $row = [
                'slot' => $slot,
                'reading_date' => ReadingDate::fromSlot($year, $month, $slot)->toDateString(),
            ];
            foreach (Fields::ALL as $field) {
                $row[$field . '_tenths'] = ($ownBySlot[$slot] ?? null)?->values->get($field);
                $row['previous_' . $field . '_tenths'] = ($previousBySlot[$slot] ?? null)?->values->get($field);
                $row['reference_' . $field . '_tenths'] = $anomaly->referenceMean($field, $month, $slot);
            }
            $slots[] = $row;
        }

        return $slots;
    }

    /**
     * @return array<int, SlotReading>
     */
    private static function bySlot(ReadingSeries $series): array
    {
        $bySlot = [];
        foreach ($series->readings as $reading) {
            $bySlot[$reading->slot] = $reading;
        }

        return $bySlot;
    }
}
