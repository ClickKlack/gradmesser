<?php

declare(strict_types=1);

namespace Gradmesser\Statistics;

use Gradmesser\Calendar\ReadingDate;

/**
 * Ein Jahr für die Ansicht A3 (SPEC 7.3): Verlauf über 72 Stichtage mit dem
 * P10–P90-Band und Median des Referenzzeitraums, Monatstabelle und Kennzahlen.
 */
final class YearStatistics
{
    private const SLOTS = 6;

    /**
     * @param string $today Tag in Ortszeit, für „läuft noch“
     * @return array<string, mixed>
     */
    public static function build(
        int $year,
        ReadingSeries $all,
        ReferencePeriod $period,
        Completeness $completeness,
        string $today,
    ): array {
        $own = $all->forYear($year);
        $reference = $all->forReferencePeriod($period);
        $anomaly = Anomaly::from($all, $period);

        return [
            'year' => $year,
            // Das laufende Jahr zählt nicht zu Trend und Ranglisten (SPEC 7.1).
            'running' => ReadingDate::fromSlot($year, 12, self::SLOTS)->toDateString() >= $today,
            'reference_period' => ['start_year' => $period->startYear, 'end_year' => $period->endYear],
            'slots' => self::slots($year, $own, $reference),
            'months' => self::months($year, $own, $reference, $completeness),
            'summary' => self::summary($year, $all, $own, $anomaly, $completeness),
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function slots(int $year, ReadingSeries $own, ReadingSeries $reference): array
    {
        $byDate = [];
        foreach ($own->readings as $reading) {
            $byDate[$reading->readingDate] = $reading;
        }
        $slots = [];
        for ($month = 1; $month <= 12; $month++) {
            for ($slot = 1; $slot <= self::SLOTS; $slot++) {
                $date = ReadingDate::fromSlot($year, $month, $slot)->toDateString();
                $usual = $reference->forSlot($month, $slot);
                $row = ['reading_date' => $date, 'month' => $month, 'slot' => $slot];
                foreach (Fields::ALL as $field) {
                    $values = $usual->values($field);
                    $row[$field . '_tenths'] = ($byDate[$date] ?? null)?->values->get($field);
                    $row['band_' . $field] = $values === [] ? null : [
                        'p10' => Descriptive::quantile($values, 0.1),
                        'median' => Descriptive::median($values),
                        'p90' => Descriptive::quantile($values, 0.9),
                    ];
                }
                $slots[] = $row;
            }
        }

        return $slots;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function months(
        int $year,
        ReadingSeries $own,
        ReadingSeries $reference,
        Completeness $completeness,
    ): array {
        $months = [];
        for ($month = 1; $month <= 12; $month++) {
            $selection = $own->forMonth($year, $month);
            $usual = new ReadingSeries(array_values(array_filter(
                $reference->readings,
                static fn (SlotReading $reading): bool => $reading->month === $month,
            )));
            $row = ['month' => $month];
            foreach (Fields::ALL as $field) {
                $summary = $selection->summary($field);
                $row[$field] = [
                    ...$summary->toArray(),
                    'reliable' => $completeness->isMonthReliable($summary->n),
                    'reference_mean_tenths' => Descriptive::mean($usual->values($field)),
                ];
            }
            $months[] = $row;
        }

        return $months;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private static function summary(
        int $year,
        ReadingSeries $all,
        ReadingSeries $own,
        Anomaly $anomaly,
        Completeness $completeness,
    ): array {
        $previous = $all->forYear($year - 1);
        $summary = [];
        foreach (Fields::ALL as $field) {
            $fieldSummary = $own->summary($field);
            $summary[$field] = [
                ...$fieldSummary->toArray(),
                'reliable' => $completeness->isYearReliable($fieldSummary->n),
                'anomaly_tenths' => $anomaly->meanAnomaly($own, $field),
                'previous_year_mean_tenths' => $previous->summary($field)->meanTenths,
                'warmest_dates' => self::datesWith($own, $field, $fieldSummary->maxTenths),
                'coldest_dates' => self::datesWith($own, $field, $fieldSummary->minTenths),
            ];
        }

        return $summary;
    }

    /**
     * @param 'current'|'min'|'max' $field
     * @return list<string>
     */
    private static function datesWith(ReadingSeries $series, string $field, ?int $tenths): array
    {
        $dates = [];
        foreach ($series->readings as $reading) {
            if ($tenths !== null && $reading->values->get($field) === $tenths) {
                $dates[] = $reading->readingDate;
            }
        }

        return $dates;
    }
}
