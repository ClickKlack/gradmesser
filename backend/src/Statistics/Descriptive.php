<?php

declare(strict_types=1);

namespace Gradmesser\Statistics;

/**
 * Kennzahlen über Werte in Zehntelgrad (SPEC 7.2). Leere Reihen ergeben NULL,
 * nie 0. Ergebnisse bleiben ungerundet, gerundet wird erst bei der Anzeige.
 */
final class Descriptive
{
    /**
     * @param list<int> $values
     */
    public static function mean(array $values): ?float
    {
        return $values === [] ? null : array_sum($values) / count($values);
    }

    /**
     * Mittlerer Wert, bei gerader Anzahl Mittel der beiden mittleren.
     *
     * @param list<int> $values
     */
    public static function median(array $values): ?float
    {
        return self::quantile($values, 0.5);
    }

    /**
     * Lineare Interpolation nach Typ 7, wie QUANTIL.INKL in Excel.
     *
     * @param list<int> $values
     */
    public static function quantile(array $values, float $probability): ?float
    {
        if ($probability < 0.0 || $probability > 1.0) {
            throw new \InvalidArgumentException('Quantil außerhalb von 0 bis 1: ' . $probability);
        }
        if ($values === []) {
            return null;
        }
        sort($values);
        $position = ($probability * (count($values) - 1));
        $lower = (int) floor($position);
        $upper = (int) ceil($position);

        return $values[$lower] + ($position - $lower) * ($values[$upper] - $values[$lower]);
    }

    /**
     * Standardabweichung der Stichprobe mit Teiler n − 1. Unter zwei Werten gibt es keine.
     *
     * @param list<int> $values
     */
    public static function standardDeviation(array $values): ?float
    {
        $count = count($values);
        if ($count < 2) {
            return null;
        }
        $mean = array_sum($values) / $count;
        $squares = array_sum(array_map(static fn (int $value): float => ($value - $mean) ** 2, $values));

        return sqrt($squares / ($count - 1));
    }

    /**
     * @param list<int> $values
     */
    public static function min(array $values): ?int
    {
        return $values === [] ? null : min($values);
    }

    /**
     * @param list<int> $values
     */
    public static function max(array $values): ?int
    {
        return $values === [] ? null : max($values);
    }

    /**
     * Rang nach Wärme: 1 + Anzahl der strikt wärmeren Werte. Gleichstand teilt sich den Rang.
     *
     * @param list<int> $values
     */
    public static function warmRank(int $value, array $values): int
    {
        return 1 + count(array_filter($values, static fn (int $other): bool => $other > $value));
    }

    /**
     * Rang nach Kälte: 1 + Anzahl der strikt kälteren Werte.
     *
     * @param list<int> $values
     */
    public static function coldRank(int $value, array $values): int
    {
        return 1 + count(array_filter($values, static fn (int $other): bool => $other < $value));
    }
}
