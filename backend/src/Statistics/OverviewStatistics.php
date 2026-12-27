<?php

declare(strict_types=1);

namespace Gradmesser\Statistics;

use Gradmesser\Calendar\ReadingDate;

/**
 * Bausteine der Desktop-Übersicht (SPEC 6.4), die keine eigene Auswertung haben:
 * „Alle Monate seit 1979“ als mittlere Slot-Abweichung je Monat und das
 * Jahresmittel bisher im Vergleich mit dem Vorjahr über dieselben Stichtage.
 */
final class OverviewStatistics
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
        $years = range(StatisticsService::FIRST_YEAR, $currentYear);
        $months = [];
        foreach (Fields::ALL as $field) {
            $months[$field] = array_map(
                static fn (int $year): array => self::monthRow($all, $anomaly, $completeness, $field, $year, $today),
                $years,
            );
        }

        return [
            'reference_period' => ['start_year' => $period->startYear, 'end_year' => $period->endYear],
            'years' => $years,
            'months' => $months,
            'year_to_date' => self::yearToDate($all, $currentYear),
        ];
    }

    /**
     * Zwölf Zellen eines Jahres. Ohne genug Werte gibt es keine Abweichung; der Monat bleibt weiß.
     *
     * @param 'current'|'min'|'max' $field
     * @return list<array{anomaly_tenths: ?float, n: int}>
     */
    private static function monthRow(
        ReadingSeries $all,
        Anomaly $anomaly,
        Completeness $completeness,
        string $field,
        int $year,
        string $today,
    ): array {
        $row = [];
        for ($month = 1; $month <= 12; $month++) {
            $selection = $all->forMonth($year, $month);
            $n = count($selection->values($field));
            $started = ReadingDate::fromSlot($year, $month, 1)->toDateString() <= $today;
            $row[] = [
                'anomaly_tenths' => $started && $completeness->isMonthReliable($n)
                    ? $anomaly->meanAnomaly($selection, $field)
                    : null,
                'n' => $n,
            ];
        }

        return $row;
    }

    /**
     * Mittel des laufenden Jahres und der Vergleich mit dem Vorjahr. Verglichen werden nur
     * Stichtage, die in beiden Jahren einen Wert haben; sonst verzerrte eine Lücke den Vergleich.
     *
     * @return array<string, mixed>
     */
    private static function yearToDate(ReadingSeries $all, int $year): array
    {
        $current = self::bySlot($all->forYear($year));
        $previous = self::bySlot($all->forYear($year - 1));
        $fields = [];
        foreach (Fields::ALL as $field) {
            $values = array_values(array_filter(
                array_map(static fn (array $slot): ?int => $slot[$field], $current),
                static fn (?int $value): bool => $value !== null,
            ));
            $paired = [];
            $earlier = [];
            foreach ($current as $key => $slot) {
                $before = $previous[$key][$field] ?? null;
                if ($slot[$field] !== null && $before !== null) {
                    $paired[] = $slot[$field];
                    $earlier[] = $before;
                }
            }
            $pairedMean = Descriptive::mean($paired);
            $previousMean = Descriptive::mean($earlier);
            $fields[$field] = [
                'n' => count($values),
                'mean_tenths' => Descriptive::mean($values),
                'paired_n' => count($paired),
                'paired_mean_tenths' => $pairedMean,
                'previous_mean_tenths' => $previousMean,
                'difference_tenths' => $pairedMean === null || $previousMean === null
                    ? null
                    : $pairedMean - $previousMean,
            ];
        }

        return ['year' => $year, 'previous_year' => $year - 1, ...$fields];
    }

    /**
     * Werte je Stichtag des Jahres, Schlüssel „Monat-Slot“.
     *
     * @return array<string, array{current: ?int, min: ?int, max: ?int}>
     */
    private static function bySlot(ReadingSeries $series): array
    {
        $slots = [];
        foreach ($series->readings as $reading) {
            $slots[$reading->month . '-' . $reading->slot] = [
                'current' => $reading->values->get('current'),
                'min' => $reading->values->get('min'),
                'max' => $reading->values->get('max'),
            ];
        }

        return $slots;
    }
}
