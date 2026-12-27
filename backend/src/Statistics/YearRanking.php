<?php

declare(strict_types=1);

namespace Gradmesser\Statistics;

/**
 * Rangliste von Jahren nach einem Mittelwert, wärmstes zuerst (SPEC 7.2):
 * Rang = 1 + Anzahl der strikt wärmeren. Bei Gleichstand steht das frühere Jahr vorn.
 */
final class YearRanking
{
    /**
     * @param array<int, float> $values Jahr => Mittel
     * @return list<array{rank: int, year: int, mean_tenths: float}>
     */
    public static function warmestFirst(array $values): array
    {
        $years = array_keys($values);
        usort($years, static fn (int $a, int $b): int => [$values[$b], $a] <=> [$values[$a], $b]);
        $ranked = [];
        foreach ($years as $year) {
            $warmer = count(array_filter($values, static fn (float $other): bool => $other > $values[$year]));
            $ranked[] = ['rank' => 1 + $warmer, 'year' => $year, 'mean_tenths' => $values[$year]];
        }

        return $ranked;
    }
}
