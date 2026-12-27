<?php

declare(strict_types=1);

namespace Gradmesser\Statistics;

/**
 * Trend A12 (SPEC 7.3): Jahresabweichungen je Messgröße und die Theil-Sen-Steigung
 * ab 1996 und ab 1979. Unvollständige Jahre und das laufende Jahr erscheinen,
 * fließen aber nicht in die Steigung ein (SPEC 7.1).
 */
final class TrendStatistics
{
    /** Ab dem Thermometerwechsel ist die Reihe einheitlich (SPEC 7.1). */
    public const DEFAULT_START = 1996;
    public const START_YEARS = [self::DEFAULT_START, StatisticsService::FIRST_YEAR];
    private const YEARS_PER_DECADE = 10;

    /**
     * @return array<string, mixed>
     */
    public static function build(
        ReadingSeries $all,
        ReferencePeriod $period,
        Completeness $completeness,
        string $today,
    ): array {
        $currentYear = (int) substr($today, 0, 4);
        $anomaly = Anomaly::from($all, $period);
        $fields = [];
        foreach (Fields::ALL as $field) {
            $years = self::years($all, $anomaly, $field, $completeness, $currentYear);
            $fields[$field] = [
                'years' => $years,
                'reliable_years' => count(array_filter($years, self::countsForTrend(...))),
                'trends' => array_map(
                    static fn (int $start): array => self::trend($years, $start),
                    self::START_YEARS,
                ),
            ];
        }

        return [
            'reference_period' => ['start_year' => $period->startYear, 'end_year' => $period->endYear],
            'year_threshold' => $completeness->yearThreshold,
            'running_year' => $currentYear,
            ...$fields,
        ];
    }

    /**
     * Alle Jahre von 1979 bis heute, auch leere, damit Lücken sichtbar bleiben.
     *
     * @param 'current'|'min'|'max' $field
     * @return list<array{year: int, anomaly_tenths: ?float, n: int, reliable: bool, running: bool}>
     */
    private static function years(
        ReadingSeries $all,
        Anomaly $anomaly,
        string $field,
        Completeness $completeness,
        int $currentYear,
    ): array {
        $rows = [];
        for ($year = StatisticsService::FIRST_YEAR; $year <= $currentYear; $year++) {
            $series = $all->forYear($year);
            $n = count($series->values($field));
            $rows[] = [
                'year' => $year,
                'anomaly_tenths' => $anomaly->meanAnomaly($series, $field),
                'n' => $n,
                'reliable' => $completeness->isYearReliable($n),
                'running' => $year === $currentYear,
            ];
        }

        return $rows;
    }

    /**
     * @param array{anomaly_tenths: ?float, reliable: bool, running: bool} $row
     */
    private static function countsForTrend(array $row): bool
    {
        return $row['reliable'] && !$row['running'] && $row['anomaly_tenths'] !== null;
    }

    /**
     * Steigung in Zehntelgrad je Jahrzehnt und die Gerade für das Diagramm.
     *
     * @param list<array{year: int, anomaly_tenths: ?float, n: int, reliable: bool, running: bool}> $years
     * @return array{start_year: int, n_years: int, slope_tenths_per_decade: ?float,
     *     line: ?array{from_year: int, from_tenths: float, to_year: int, to_tenths: float}}
     */
    private static function trend(array $years, int $start): array
    {
        $points = [];
        foreach ($years as $row) {
            if ($row['year'] >= $start && self::countsForTrend($row) && $row['anomaly_tenths'] !== null) {
                $points[$row['year']] = $row['anomaly_tenths'];
            }
        }
        $slope = TheilSen::slope($points);
        $intercept = $slope === null ? null : TheilSen::intercept($points, $slope);
        $line = null;
        // Die Jahre kommen aufsteigend, also sind erster und letzter Schlüssel die Enden.
        $first = array_key_first($points);
        $last = array_key_last($points);
        if ($slope !== null && $intercept !== null && $first !== null) {
            $line = [
                'from_year' => $first,
                'from_tenths' => $intercept + $slope * $first,
                'to_year' => $last,
                'to_tenths' => $intercept + $slope * $last,
            ];
        }

        return [
            'start_year' => $start,
            'n_years' => count($points),
            'slope_tenths_per_decade' => $slope === null ? null : $slope * self::YEARS_PER_DECADE,
            'line' => $line,
        ];
    }
}
