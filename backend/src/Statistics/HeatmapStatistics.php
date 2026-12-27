<?php

declare(strict_types=1);

namespace Gradmesser\Statistics;

use Gradmesser\Calendar\ReadingDate;

/**
 * Heatmap A9 (SPEC 7.3): Jahre × 72 Stichtage, je Zelle Wert und Abweichung vom
 * üblichen Wert desselben Stichtags. „due“ nennt je Jahr, wie viele Stichtage schon
 * vorbei sind. So unterscheidet die Anzeige eine Lücke von einem Stichtag, der
 * noch kommt.
 */
final class HeatmapStatistics
{
    public const SLOTS_PER_YEAR = 12 * ReadingDate::LAST_SLOT;

    /**
     * @return array<string, mixed>
     */
    public static function build(ReadingSeries $all, ReferencePeriod $period, string $today): array
    {
        $anomaly = Anomaly::from($all, $period);
        $byIndex = [];
        foreach ($all->readings as $reading) {
            $byIndex[SlotIndex::of($reading)] = $reading->values;
        }
        $currentYear = (int) substr($today, 0, 4);
        $years = [];
        $fields = array_fill_keys(Fields::ALL, ['values' => [], 'anomalies' => []]);
        for ($year = StatisticsService::FIRST_YEAR; $year <= $currentYear; $year++) {
            $years[] = ['year' => $year, 'due' => self::due($year, $today)];
            foreach (Fields::ALL as $field) {
                $values = [];
                $anomalies = [];
                foreach (self::slots($year) as [$month, $slot, $index]) {
                    $value = ($byIndex[$index] ?? null)?->get($field);
                    $mean = $anomaly->referenceMean($field, $month, $slot);
                    $values[] = $value;
                    $anomalies[] = $value === null || $mean === null ? null : $value - $mean;
                }
                $fields[$field]['values'][] = $values;
                $fields[$field]['anomalies'][] = $anomalies;
            }
        }

        return [
            'reference_period' => ['start_year' => $period->startYear, 'end_year' => $period->endYear],
            'years' => $years,
            ...$fields,
        ];
    }

    /**
     * Die 72 Stichtage eines Jahres mit Monat, Slot und laufender Nummer wie in SlotIndex.
     *
     * @return list<array{int, int, int}>
     */
    private static function slots(int $year): array
    {
        $slots = [];
        for ($month = 1; $month <= 12; $month++) {
            for ($slot = 1; $slot <= ReadingDate::LAST_SLOT; $slot++) {
                $slots[] = [$month, $slot, $year * self::SLOTS_PER_YEAR + count($slots)];
            }
        }

        return $slots;
    }

    /** Anzahl der Stichtage des Jahres bis einschließlich heute. */
    private static function due(int $year, string $today): int
    {
        $count = 0;
        for ($month = 1; $month <= 12; $month++) {
            for ($slot = 1; $slot <= ReadingDate::LAST_SLOT; $slot++) {
                if (ReadingDate::fromSlot($year, $month, $slot)->toDateString() <= $today) {
                    $count++;
                }
            }
        }

        return $count;
    }
}
