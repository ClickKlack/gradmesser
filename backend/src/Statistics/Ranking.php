<?php

declare(strict_types=1);

namespace Gradmesser\Statistics;

/**
 * Ranglisten nach SPEC 7.2: Rang = 1 + Anzahl der strikt besseren Werte.
 * Gleiche Werte teilen sich den Rang; bei Gleichstand steht der frühere zuerst.
 */
final class Ranking
{
    /**
     * Alle Einträge bis einschließlich Rang $limit. Gleichstand am Ende bleibt
     * vollständig, damit kein gleich guter Wert willkürlich fehlt.
     *
     * @template T of array{value_tenths: int, reading_date: string}
     * @param list<T> $entries
     * @return list<array{rank: int, entry: T}>
     */
    public static function top(array $entries, bool $highest, int $limit): array
    {
        usort($entries, static function (array $a, array $b) use ($highest): int {
            $byValue = $highest ? $b['value_tenths'] <=> $a['value_tenths'] : $a['value_tenths'] <=> $b['value_tenths'];

            return $byValue !== 0 ? $byValue : strcmp($a['reading_date'], $b['reading_date']);
        });
        $ranked = [];
        $previous = null;
        $rank = 0;
        foreach ($entries as $index => $entry) {
            if ($entry['value_tenths'] !== $previous) {
                $rank = $index + 1;
                $previous = $entry['value_tenths'];
            }
            if ($rank > $limit) {
                break;
            }
            $ranked[] = ['rank' => $rank, 'entry' => $entry];
        }

        return $ranked;
    }
}
