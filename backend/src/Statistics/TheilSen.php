<?php

declare(strict_types=1);

namespace Gradmesser\Statistics;

/**
 * Robuste Gerade nach Theil und Sen (SPEC 7.2): Steigung ist der Median aller
 * paarweisen Steigungen, einzelne Ausreißerjahre ziehen sie kaum.
 */
final class TheilSen
{
    /**
     * Steigung je Einheit von x; unter zwei Punkten gibt es keine.
     *
     * @param array<int, float> $points x => y
     */
    public static function slope(array $points): ?float
    {
        $xs = array_keys($points);
        $slopes = [];
        $count = count($xs);
        for ($i = 0; $i < $count; $i++) {
            for ($j = $i + 1; $j < $count; $j++) {
                $slopes[] = ($points[$xs[$j]] - $points[$xs[$i]]) / ($xs[$j] - $xs[$i]);
            }
        }

        return self::median($slopes);
    }

    /**
     * Achsenabschnitt als Median von y − Steigung · x, passend zur Steigung.
     *
     * @param array<int, float> $points x => y
     */
    public static function intercept(array $points, float $slope): ?float
    {
        $offsets = [];
        foreach ($points as $x => $y) {
            $offsets[] = $y - $slope * $x;
        }

        return self::median($offsets);
    }

    /**
     * @param list<float> $values
     */
    private static function median(array $values): ?float
    {
        if ($values === []) {
            return null;
        }
        sort($values);
        $middle = intdiv(count($values), 2);

        return count($values) % 2 === 1 ? $values[$middle] : ($values[$middle - 1] + $values[$middle]) / 2;
    }
}
