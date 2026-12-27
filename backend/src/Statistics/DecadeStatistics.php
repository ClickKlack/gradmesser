<?php

declare(strict_types=1);

namespace Gradmesser\Statistics;

use Gradmesser\Calendar\ReadingDate;

/**
 * Jahrzehnte, A8 (SPEC 7.3): Kennzahlen über alle Einzelwerte eines Jahrzehnts
 * mit Anzahl und Vollständigkeit. Die 1970er umfassen nur 1979, das laufende
 * Jahrzehnt zählt nur Stichtage bis heute.
 */
final class DecadeStatistics
{
    /**
     * @return array<string, mixed>
     */
    public static function build(
        ReadingSeries $all,
        ReferencePeriod $period,
        Completeness $completeness,
        string $today,
    ): array {
        $anomaly = Anomaly::from($all, $period);
        $currentYear = (int) substr($today, 0, 4);
        $decades = [];
        for ($decade = intdiv(StatisticsService::FIRST_YEAR, 10) * 10; $decade <= $currentYear; $decade += 10) {
            $from = max($decade, StatisticsService::FIRST_YEAR);
            $to = min($decade + 9, $currentYear);
            $series = $all->forYears($from, $to);
            $row = [
                'decade' => $decade,
                'from_year' => $from,
                'to_year' => $to,
                'running' => $decade + 9 >= $currentYear,
                'expected' => self::expected($from, $to, $today),
            ];
            foreach (Fields::ALL as $field) {
                $values = $series->values($field);
                $row[$field] = [
                    ...FieldSummary::of($values)->toArray(),
                    'standard_deviation_tenths' => Descriptive::standardDeviation($values),
                    'anomaly_tenths' => $anomaly->meanAnomaly($series, $field),
                    'reliable_years' => self::reliableYears($series, $field, $from, $to, $currentYear, $completeness),
                ];
            }
            $decades[] = $row;
        }

        return [
            'reference_period' => ['start_year' => $period->startYear, 'end_year' => $period->endYear],
            'year_threshold' => $completeness->yearThreshold,
            'decades' => $decades,
        ];
    }

    /** Stichtage von Jahresbeginn $from bis heute oder Ende $to. */
    private static function expected(int $from, int $to, string $today): int
    {
        $dates = ReadingDate::range(ReadingDate::fromSlot($from, 1, 1), ReadingDate::fromSlot($to, 12, 6));

        return count(array_filter($dates, static fn (ReadingDate $date): bool => $date->toDateString() <= $today));
    }

    /**
     * Belastbare abgeschlossene Jahre; das laufende Jahr zählt nie (SPEC 7.1).
     *
     * @param 'current'|'min'|'max' $field
     */
    private static function reliableYears(
        ReadingSeries $series,
        string $field,
        int $from,
        int $to,
        int $currentYear,
        Completeness $completeness,
    ): int {
        $count = 0;
        for ($year = $from; $year <= min($to, $currentYear - 1); $year++) {
            if ($completeness->isYearReliable(count($series->forYear($year)->values($field)))) {
                $count++;
            }
        }

        return $count;
    }
}
