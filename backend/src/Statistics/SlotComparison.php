<?php

declare(strict_types=1);

namespace Gradmesser\Statistics;

use Gradmesser\Capture\ReadingValues;

/**
 * Kurze Einordnung nach dem Speichern (SPEC 5.4): Vorjahr und langjähriges Mittel
 * des Stichtagswerts, dazu Rekorde aller drei Messgrößen an diesem Stichtag.
 */
final class SlotComparison
{
    /**
     * @param array<int, ReadingValues> $byYear Alle Jahre dieses (month, slot), das gespeicherte eingeschlossen
     * @return array{previous_year: array{year: int, current_tenths: ?int},
     *     reference_mean: array{start_year: int, end_year: int, mean_tenths: ?float, n: int},
     *     records: list<array{field: string, kind: string, since: int}>}
     */
    public static function compute(int $year, array $byYear, ReferencePeriod $period): array
    {
        return [
            'previous_year' => [
                'year' => $year - 1,
                'current_tenths' => ($byYear[$year - 1] ?? null)?->currentTenths,
            ],
            'reference_mean' => self::referenceMean($byYear, $period),
            'records' => isset($byYear[$year]) ? self::records($year, $byYear) : [],
        ];
    }

    /**
     * @param array<int, ReadingValues> $byYear
     * @return array{start_year: int, end_year: int, mean_tenths: ?float, n: int}
     */
    private static function referenceMean(array $byYear, ReferencePeriod $period): array
    {
        $values = [];
        foreach ($byYear as $year => $reading) {
            if ($period->contains($year) && $reading->currentTenths !== null) {
                $values[] = $reading->currentTenths;
            }
        }

        return [
            'start_year' => $period->startYear,
            'end_year' => $period->endYear,
            // Ungerundet: Gerundet wird erst bei der Anzeige (CLAUDE.md, Kapitel 5).
            'mean_tenths' => $values === [] ? null : array_sum($values) / count($values),
            'n' => count($values),
        ];
    }

    /**
     * Rekord heißt: wärmer oder kälter als in jedem anderen Jahr, Gleichstand zählt nicht.
     *
     * @param array<int, ReadingValues> $byYear
     * @return list<array{field: string, kind: string, since: int}>
     */
    private static function records(int $year, array $byYear): array
    {
        $records = [];
        foreach (ReadingValues::FIELDS as $field) {
            $value = $byYear[$year]->get($field);
            $others = [];
            foreach ($byYear as $otherYear => $reading) {
                $other = $reading->get($field);
                if ($otherYear !== $year && $other !== null) {
                    $others[$otherYear] = $other;
                }
            }
            if ($value === null || $others === []) {
                continue;
            }
            $since = min(min(array_keys($others)), $year);
            if ($value > max($others)) {
                $records[] = ['field' => $field, 'kind' => 'warm', 'since' => $since];
            } elseif ($value < min($others)) {
                $records[] = ['field' => $field, 'kind' => 'cold', 'since' => $since];
            }
        }

        return $records;
    }
}
