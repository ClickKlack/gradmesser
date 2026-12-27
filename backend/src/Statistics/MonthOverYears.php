<?php

declare(strict_types=1);

namespace Gradmesser\Statistics;

use Gradmesser\Calendar\ReadingDate;

/**
 * Ein Monat über alle Jahre, A6 (SPEC 7.3): etwa „alle Julis seit 1979“ als
 * Zeitreihe und Rangliste. Mittel und Median gehen über alle Einzelwerte,
 * wie die Spalte „Gesamt“ der Zahlentabellen.
 */
final class MonthOverYears
{
    /**
     * @return array<string, mixed>
     */
    public static function build(
        int $month,
        ReadingSeries $all,
        ReferencePeriod $period,
        Completeness $completeness,
        string $today,
    ): array {
        $calendarMonth = $all->forCalendarMonth($month);
        $reference = $calendarMonth->forReferencePeriod($period);
        $currentYear = (int) substr($today, 0, 4);
        $fields = [];
        foreach (Fields::ALL as $field) {
            $years = [];
            $means = [];
            for ($year = StatisticsService::FIRST_YEAR; $year <= $currentYear; $year++) {
                // Ein Monat, der noch nicht begonnen hat, gehört nicht in die Reihe.
                if (sprintf('%04d-%02d-01', $year, $month) > $today) {
                    break;
                }
                $summary = $calendarMonth->forYear($year)->summary($field);
                $running = ReadingDate::fromSlot($year, $month, ReadingDate::LAST_SLOT)->toDateString() >= $today;
                $reliable = $completeness->isMonthReliable($summary->n);
                $years[] = [...$summary->toArray(), 'year' => $year, 'reliable' => $reliable, 'running' => $running];
                if ($reliable && !$running && $summary->meanTenths !== null) {
                    $means[$year] = $summary->meanTenths;
                }
            }
            $fields[$field] = [
                'summary' => $calendarMonth->summary($field)->toArray(),
                'reference' => $reference->summary($field)->toArray(),
                'years' => $years,
                'ranking' => YearRanking::warmestFirst($means),
            ];
        }

        return [
            'month' => $month,
            'reference_period' => ['start_year' => $period->startYear, 'end_year' => $period->endYear],
            ...$fields,
        ];
    }
}
