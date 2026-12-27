<?php

declare(strict_types=1);

namespace Gradmesser\Statistics;

use Gradmesser\Calendar\ReadingDate;

/**
 * Vollständigkeit A14 (SPEC 7.3): erfasste Stichtage je Jahr und Messgröße und
 * die Lücken. Im laufenden Jahr zählen nur Stichtage bis heute als erwartet.
 */
final class CompletenessStatistics
{
    /**
     * @return array<string, mixed>
     */
    public static function build(ReadingSeries $all, Completeness $completeness, string $today): array
    {
        $currentYear = (int) substr($today, 0, 4);
        $rows = [];
        for ($year = $currentYear; $year >= StatisticsService::FIRST_YEAR; $year--) {
            $rows[] = self::year($all->forYear($year), $year, $completeness, $today);
        }

        return ['year_threshold' => $completeness->yearThreshold, 'running_year' => $currentYear, 'years' => $rows];
    }

    /**
     * @return array<string, mixed>
     */
    private static function year(ReadingSeries $series, int $year, Completeness $completeness, string $today): array
    {
        $recorded = [];
        foreach ($series->readings as $reading) {
            $recorded[$reading->readingDate] = true;
        }
        $expected = array_values(array_filter(
            array_map(
                static fn (ReadingDate $date): string => $date->toDateString(),
                ReadingDate::range(ReadingDate::fromSlot($year, 1, 1), ReadingDate::fromSlot($year, 12, 6)),
            ),
            static fn (string $date): bool => $date <= $today,
        ));
        $row = [
            'year' => $year,
            'running' => $year === (int) substr($today, 0, 4),
            'expected' => count($expected),
            'readings' => count($series->readings),
        ];
        foreach (Fields::ALL as $field) {
            $n = count($series->values($field));
            $row[$field] = ['n' => $n, 'reliable' => $completeness->isYearReliable($n)];
        }
        $row['missing'] = array_values(array_filter(
            $expected,
            static fn (string $date): bool => !isset($recorded[$date]),
        ));

        return $row;
    }
}
