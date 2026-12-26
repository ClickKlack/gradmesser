<?php

declare(strict_types=1);

namespace Gradmesser\Statistics;

/**
 * Zahlentabellen T1 bis T3 (SPEC 7.6). Jede Kennzahl wird über die Einzelwerte
 * gebildet, nie über Monatswerte, damit lückenhafte Monate nicht verzerren.
 */
final class Tables
{
    /** @var list<string> */
    public const STATISTICS = ['mean', 'median', 'min', 'max'];

    /** HT ab 30 °C zählt als Hitzezeitraum (SPEC 7.2). */
    private const HOT_TENTHS = 300;

    /**
     * Gewählte Kennzahl über Einzelwerte, null ohne Werte.
     *
     * @param list<int> $values
     */
    public static function statistic(string $statistic, array $values): ?float
    {
        $result = match ($statistic) {
            'mean' => Descriptive::mean($values),
            'median' => Descriptive::median($values),
            'min' => Descriptive::min($values),
            'max' => Descriptive::max($values),
            default => throw new \InvalidArgumentException('Unbekannte Kennzahl: ' . $statistic),
        };

        return $result === null ? null : (float) $result;
    }

    /**
     * T1: zwölf Monate und die Zeile „Jahr“, Jahre als Spalten.
     *
     * @param 'current'|'min'|'max' $field
     * @return array<string, mixed>
     */
    public static function months(
        ReadingSeries $all,
        string $field,
        string $statistic,
        int $from,
        int $to,
        ReferencePeriod $period,
        Completeness $completeness,
    ): array {
        $shown = self::grouped($all->forYears($from, $to), $field);
        $usual = self::grouped($all->forReferencePeriod($period), $field);

        $rows = [];
        for ($month = 1; $month <= 12; $month++) {
            $cells = [];
            for ($year = $from; $year <= $to; $year++) {
                $values = $shown['month'][$month][$year] ?? [];
                $cells[] = self::cell($year, $statistic, $values, $completeness->isMonthReliable(count($values)));
            }
            $rows[] = self::row(
                ['month' => $month],
                $cells,
                self::summary($statistic, self::flatten($shown['month'][$month] ?? [])),
                self::summary($statistic, self::flatten($usual['month'][$month] ?? [])),
            );
        }

        $yearCells = [];
        for ($year = $from; $year <= $to; $year++) {
            $values = $shown['year'][$year] ?? [];
            $yearCells[] = self::cell($year, $statistic, $values, $completeness->isYearReliable(count($values)));
        }

        return [
            'rows' => $rows,
            'year_row' => self::row(
                [],
                $yearCells,
                self::summary($statistic, self::flatten($shown['year'])),
                self::summary($statistic, self::flatten($usual['year'])),
            ),
        ];
    }

    /**
     * T2: alle 72 Stichtage mit Einzelwerten; „Gesamt“ und „Üblich“ sind Mittelwerte.
     *
     * @param 'current'|'min'|'max' $field
     * @return array<string, mixed>
     */
    public static function days(ReadingSeries $all, string $field, int $from, int $to, ReferencePeriod $period): array
    {
        $shown = [];
        foreach ($all->forYears($from, $to)->readings as $reading) {
            $shown[$reading->month][$reading->slot][$reading->year] = $reading->values->get($field);
        }
        $usual = [];
        foreach ($all->forReferencePeriod($period)->readings as $reading) {
            $value = $reading->values->get($field);
            if ($value !== null) {
                $usual[$reading->month][$reading->slot][] = $value;
            }
        }

        $rows = [];
        for ($month = 1; $month <= 12; $month++) {
            for ($slot = 1; $slot <= 6; $slot++) {
                $cells = [];
                $values = [];
                for ($year = $from; $year <= $to; $year++) {
                    $value = $shown[$month][$slot][$year] ?? null;
                    if ($value !== null) {
                        $values[] = $value;
                    }
                    $cells[] = self::cell($year, 'mean', $value === null ? [] : [$value], true);
                }
                $rows[] = self::row(
                    ['month' => $month, 'slot' => $slot],
                    $cells,
                    self::summary('mean', $values),
                    self::summary('mean', $usual[$month][$slot] ?? []),
                );
            }
        }

        return ['rows' => $rows];
    }

    /**
     * T3: ein Jahr je Zeile, neueste oben, mit Kennzahlen aller Messgrößen.
     *
     * @return list<array<string, mixed>>
     */
    public static function years(ReadingSeries $all, int $from, int $to, Completeness $completeness): array
    {
        $rows = [];
        for ($year = $to; $year >= $from; $year--) {
            $own = $all->forYear($year);
            $row = [
                'year' => $year,
                'readings' => count($own->readings),
                'frost' => count(array_filter($own->values('min'), static fn (int $v): bool => $v < 0)),
                'hot' => count(array_filter($own->values('max'), static fn (int $v): bool => $v >= self::HOT_TENTHS)),
            ];
            foreach (Fields::ALL as $field) {
                $summary = $own->summary($field);
                $row[$field] = [...$summary->toArray(), 'reliable' => $completeness->isYearReliable($summary->n)];
            }
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * @param list<int> $values
     * @return array{year: int, value: ?float, n: int, reliable: bool}
     */
    private static function cell(int $year, string $statistic, array $values, bool $reliable): array
    {
        return [
            'year' => $year,
            'value' => self::statistic($statistic, $values),
            'n' => count($values),
            'reliable' => $reliable,
        ];
    }

    /**
     * @param list<int> $values
     * @return array{value: ?float, n: int}
     */
    private static function summary(string $statistic, array $values): array
    {
        return ['value' => self::statistic($statistic, $values), 'n' => count($values)];
    }

    /**
     * Zeile mit Abweichung zu „Üblich“ und Hervorhebung des wärmsten und kältesten
     * Jahres. Es zählen nur belastbare Zellen, bei Gleichstand alle (SPEC 7.6).
     *
     * @param array<string, int> $label
     * @param list<array{year: int, value: ?float, n: int, reliable: bool}> $cells
     * @param array{value: ?float, n: int} $total
     * @param array{value: ?float, n: int} $usual
     * @return array<string, mixed>
     */
    private static function row(array $label, array $cells, array $total, array $usual): array
    {
        $counted = array_values(array_filter(
            array_map(static fn (array $cell): ?float => $cell['reliable'] ? $cell['value'] : null, $cells),
            static fn (?float $value): bool => $value !== null,
        ));
        // Mit nur einem Wert gibt es nichts zu vergleichen.
        $warmest = count($counted) > 1 ? max($counted) : null;
        $coldest = count($counted) > 1 ? min($counted) : null;

        return [
            ...$label,
            'cells' => array_map(static fn (array $cell): array => [
                ...$cell,
                'anomaly' => $cell['value'] === null || $usual['value'] === null
                    ? null
                    : $cell['value'] - $usual['value'],
                'warmest' => $cell['reliable'] && $cell['value'] !== null && $cell['value'] === $warmest,
                'coldest' => $cell['reliable'] && $cell['value'] !== null && $cell['value'] === $coldest,
            ], $cells),
            'total' => $total,
            'usual' => $usual,
        ];
    }

    /**
     * Werte je Monat und Jahr sowie je Jahr.
     *
     * @param 'current'|'min'|'max' $field
     * @return array{month: array<int, array<int, list<int>>>, year: array<int, list<int>>}
     */
    private static function grouped(ReadingSeries $series, string $field): array
    {
        $grouped = ['month' => [], 'year' => []];
        foreach ($series->readings as $reading) {
            $value = $reading->values->get($field);
            if ($value !== null) {
                $grouped['month'][$reading->month][$reading->year][] = $value;
                $grouped['year'][$reading->year][] = $value;
            }
        }

        return $grouped;
    }

    /**
     * @param array<int, list<int>> $groups
     * @return list<int>
     */
    private static function flatten(array $groups): array
    {
        return array_merge([], ...array_values($groups));
    }
}
