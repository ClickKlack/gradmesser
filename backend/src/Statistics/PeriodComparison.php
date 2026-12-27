<?php

declare(strict_types=1);

namespace Gradmesser\Statistics;

/**
 * Zeiträume vergleichen, A5 (SPEC 7.3): zwei frei wählbare Spannen von Jahren,
 * je Monat und fürs ganze Jahr Mittel, Median und Streuung über alle Einzelwerte
 * sowie die Differenz B − A.
 */
final class PeriodComparison
{
    /**
     * @return array<string, mixed>
     */
    public static function build(ReferencePeriod $first, ReferencePeriod $second, ReadingSeries $all): array
    {
        $a = $all->forReferencePeriod($first);
        $b = $all->forReferencePeriod($second);
        $fields = [];
        foreach (Fields::ALL as $field) {
            $months = [];
            for ($month = 1; $month <= 12; $month++) {
                $months[] = [
                    'month' => $month,
                    ...self::pair($a->forCalendarMonth($month), $b->forCalendarMonth($month), $field),
                ];
            }
            $fields[$field] = ['months' => $months, 'year' => self::pair($a, $b, $field)];
        }

        return [
            'a' => ['start_year' => $first->startYear, 'end_year' => $first->endYear],
            'b' => ['start_year' => $second->startYear, 'end_year' => $second->endYear],
            ...$fields,
        ];
    }

    /**
     * @param 'current'|'min'|'max' $field
     * @return array{a: array<string, mixed>, b: array<string, mixed>, difference_mean_tenths: ?float,
     *     difference_median_tenths: ?float}
     */
    private static function pair(ReadingSeries $a, ReadingSeries $b, string $field): array
    {
        $first = self::figures($a->values($field));
        $second = self::figures($b->values($field));

        return [
            'a' => $first,
            'b' => $second,
            'difference_mean_tenths' => self::difference($first['mean_tenths'], $second['mean_tenths']),
            'difference_median_tenths' => self::difference($first['median_tenths'], $second['median_tenths']),
        ];
    }

    /**
     * @param list<int> $values
     * @return array{n: int, mean_tenths: ?float, median_tenths: ?float, standard_deviation_tenths: ?float}
     */
    private static function figures(array $values): array
    {
        return [
            'n' => count($values),
            'mean_tenths' => Descriptive::mean($values),
            'median_tenths' => Descriptive::median($values),
            'standard_deviation_tenths' => Descriptive::standardDeviation($values),
        ];
    }

    private static function difference(?float $a, ?float $b): ?float
    {
        return $a === null || $b === null ? null : $b - $a;
    }
}
