<?php

declare(strict_types=1);

namespace Gradmesser\Statistics;

/**
 * Verteilung A13 (SPEC 7.3): je Monat über alle Jahre die Kennzahlen für den
 * Boxplot und ein Histogramm in Klassen zu 1 °C. Klassen ohne Werte zwischen dem
 * tiefsten und dem höchsten Wert bleiben mit 0 stehen, damit das Histogramm keine
 * Lücken zusammenschiebt.
 */
final class DistributionStatistics
{
    /** Breite einer Klasse in Zehntelgrad. */
    public const BIN_TENTHS = 10;

    /**
     * @return array<string, mixed>
     */
    public static function build(ReadingSeries $all): array
    {
        $fields = [];
        foreach (Fields::ALL as $field) {
            $months = [];
            for ($month = 1; $month <= 12; $month++) {
                $months[] = ['month' => $month, ...self::figures($all->forCalendarMonth($month)->values($field))];
            }
            $fields[$field] = ['months' => $months];
        }

        return ['bin_tenths' => self::BIN_TENTHS, ...$fields];
    }

    /**
     * @param list<int> $values
     * @return array<string, mixed>
     */
    private static function figures(array $values): array
    {
        return [
            'n' => count($values),
            'min_tenths' => Descriptive::min($values),
            'p25_tenths' => Descriptive::quantile($values, 0.25),
            'median_tenths' => Descriptive::median($values),
            'p75_tenths' => Descriptive::quantile($values, 0.75),
            'max_tenths' => Descriptive::max($values),
            'histogram' => self::histogram($values),
        ];
    }

    /**
     * Klassen von „ab“ bis unter „ab + 1 °C“; −0,5 °C gehört in die Klasse ab −1 °C.
     *
     * @param list<int> $values
     * @return list<array{from_tenths: int, count: int}>
     */
    private static function histogram(array $values): array
    {
        $counts = [];
        foreach ($values as $value) {
            $bin = self::binOf($value);
            $counts[$bin] = ($counts[$bin] ?? 0) + 1;
        }
        if ($counts === []) {
            return [];
        }
        $histogram = [];
        for ($bin = min(array_keys($counts)); $bin <= max(array_keys($counts)); $bin += self::BIN_TENTHS) {
            $histogram[] = ['from_tenths' => $bin, 'count' => $counts[$bin] ?? 0];
        }

        return $histogram;
    }

    private static function binOf(int $value): int
    {
        return (int) floor($value / self::BIN_TENTHS) * self::BIN_TENTHS;
    }
}
