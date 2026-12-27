<?php

declare(strict_types=1);

namespace Gradmesser\Statistics;

use Gradmesser\Calendar\ReadingDate;

/**
 * Jahreszeiten über alle Jahre, A7 (SPEC 7.3). Meteorologisch: Der Winter 2026
 * umfasst Dezember 2025 bis Februar 2026. Eine Jahreszeit zählt für die Rangliste
 * mit demselben Anteil an Stichtagen wie ein Jahr, bei 58 von 72 also ab 15 von 18.
 */
final class SeasonStatistics
{
    public const SEASONS = [Season::WINTER, Season::SPRING, Season::SUMMER, Season::AUTUMN];
    public const SLOTS_PER_SEASON = 18;
    /** Letzter Monat jeder Jahreszeit, für „läuft noch“. */
    private const LAST_MONTH = [Season::WINTER => 2, Season::SPRING => 5, Season::SUMMER => 8, Season::AUTUMN => 11];

    /**
     * @return array<string, mixed>
     */
    public static function build(
        ReadingSeries $all,
        ReferencePeriod $period,
        Completeness $completeness,
        string $today,
    ): array {
        $threshold = self::threshold($completeness);
        $anomaly = Anomaly::from($all, $period);
        $grouped = self::group($all);
        $currentYear = (int) substr($today, 0, 4);
        $seasons = [];
        foreach (self::SEASONS as $season) {
            foreach (Fields::ALL as $field) {
                $seasons[$season][$field] = self::field(
                    $grouped[$season] ?? [],
                    $season,
                    $field,
                    $period,
                    $anomaly,
                    $threshold,
                    $today,
                    $currentYear,
                );
            }
        }

        return [
            'reference_period' => ['start_year' => $period->startYear, 'end_year' => $period->endYear],
            'season_threshold' => $threshold,
            'seasons' => $seasons,
        ];
    }

    /** Anteil des Jahres-Schwellwerts, aufgerundet: 58 von 72 ergibt 15 von 18. */
    public static function threshold(Completeness $completeness): int
    {
        return (int) ceil($completeness->yearThreshold * self::SLOTS_PER_SEASON / Completeness::SLOTS_PER_YEAR);
    }

    /** Erster Tag der Jahreszeit; der Winter beginnt im Dezember des Vorjahres. */
    private static function firstDay(string $season, int $year): string
    {
        $month = self::LAST_MONTH[$season] - 2;

        return $month < 1 ? sprintf('%04d-12-01', $year - 1) : sprintf('%04d-%02d-01', $year, $month);
    }

    /**
     * @return array<string, array<int, list<SlotReading>>> Jahreszeit => Jahr => Ablesungen
     */
    private static function group(ReadingSeries $all): array
    {
        $grouped = [];
        foreach ($all->readings as $reading) {
            $season = Season::of($reading->year, $reading->month);
            $grouped[$season['season']][$season['year']][] = $reading;
        }

        return $grouped;
    }

    /**
     * @param array<int, list<SlotReading>> $byYear
     * @param 'current'|'min'|'max' $field
     * @return array<string, mixed>
     */
    private static function field(
        array $byYear,
        string $season,
        string $field,
        ReferencePeriod $period,
        Anomaly $anomaly,
        int $threshold,
        string $today,
        int $currentYear,
    ): array {
        $years = [];
        $means = [];
        $referenceValues = [];
        // Der Winter 1979 beginnt im Dezember 1978, vor den Aufzeichnungen; er bleibt unvollständig.
        for ($year = StatisticsService::FIRST_YEAR; $year <= $currentYear; $year++) {
            if (self::firstDay($season, $year) > $today) {
                break;
            }
            $series = new ReadingSeries($byYear[$year] ?? []);
            $summary = $series->summary($field);
            $running = ReadingDate::fromSlot($year, self::LAST_MONTH[$season], ReadingDate::LAST_SLOT)
                ->toDateString() >= $today;
            $reliable = $summary->n >= $threshold;
            $years[] = [
                ...$summary->toArray(),
                'year' => $year,
                'anomaly_tenths' => $anomaly->meanAnomaly($series, $field),
                'reliable' => $reliable,
                'running' => $running,
            ];
            if ($reliable && !$running && $summary->meanTenths !== null) {
                $means[$year] = $summary->meanTenths;
            }
            if ($period->contains($year)) {
                array_push($referenceValues, ...$series->values($field));
            }
        }

        return [
            'reference' => FieldSummary::of($referenceValues)->toArray(),
            'years' => $years,
            'ranking' => YearRanking::warmestFirst($means),
        ];
    }
}
