<?php

declare(strict_types=1);

namespace Gradmesser\Statistics;

use Gradmesser\Bootstrap;
use Gradmesser\Calendar\ReadingDate;
use Gradmesser\Clock\Clock;
use Gradmesser\Repository\ReadingRepository;
use Gradmesser\Settings\AnalysisSetting;

/**
 * Auswertungen A2 bis A14 (SPEC 7.3). Rechnet immer über die ganze Reihe, weil
 * Referenz und Vorjahr außerhalb des gewählten Zeitraums liegen.
 */
final class StatisticsService
{
    /** Beginn der Aufzeichnungen (SPEC 1). */
    public const FIRST_YEAR = 1979;

    public function __construct(
        private readonly ReadingRepository $readings,
        private readonly Clock $clock,
        private readonly AnalysisSetting $analysis,
        private readonly StationSeriesLoader $station,
    ) {
    }

    /** Heutiger Tag in Ortszeit, auch wenn die Uhr in UTC läuft. */
    public function today(): string
    {
        return $this->clock->now()->setTimezone(new \DateTimeZone(Bootstrap::TIMEZONE))->format('Y-m-d');
    }

    /**
     * @return array<string, mixed>
     */
    public function month(int $year, int $month): array
    {
        $result = MonthStatistics::build(
            $year,
            $month,
            $this->readings->findSeries(),
            $this->analysis->referencePeriod(),
            $this->analysis->completeness(),
            $this->today(),
        );

        return $this->withStation($result, ReadingDate::range(
            ReadingDate::fromSlot($year, $month, 1),
            ReadingDate::fromSlot($year, $month, ReadingDate::LAST_SLOT),
        ));
    }

    /**
     * @return array<string, mixed>
     */
    public function year(int $year): array
    {
        $result = YearStatistics::build(
            $year,
            $this->readings->findSeries(),
            $this->analysis->referencePeriod(),
            $this->analysis->completeness(),
            $this->today(),
        );

        return $this->withStation($result, ReadingDate::range(
            ReadingDate::fromSlot($year, 1, 1),
            ReadingDate::fromSlot($year, 12, ReadingDate::LAST_SLOT),
        ));
    }

    /**
     * Rekorde A10, auf Wunsch nur für einen Monat aller Jahre.
     *
     * @return array<string, mixed>
     */
    public function records(?int $month): array
    {
        return Records::build($this->readings->findSeries(), $month);
    }

    /**
     * Frost und Hitze A11.
     *
     * @return array<string, mixed>
     */
    public function frostAndHeat(): array
    {
        return FrostAndHeat::build($this->readings->findSeries(), $this->analysis->completeness(), $this->today());
    }

    /**
     * Trend A12.
     *
     * @return array<string, mixed>
     */
    public function trend(): array
    {
        return TrendStatistics::build(
            $this->readings->findSeries(),
            $this->analysis->referencePeriod(),
            $this->analysis->completeness(),
            $this->today(),
        );
    }

    /**
     * Ein Monat über alle Jahre, A6.
     *
     * @return array<string, mixed>
     */
    public function monthOverYears(int $month): array
    {
        $all = $this->readings->findSeries();
        $result = MonthOverYears::build(
            $month,
            $all,
            $this->analysis->referencePeriod(),
            $this->analysis->completeness(),
            $this->today(),
        );
        $dates = [];
        for ($year = self::FIRST_YEAR; $year <= (int) substr($this->today(), 0, 4); $year++) {
            for ($slot = 1; $slot <= ReadingDate::LAST_SLOT; $slot++) {
                $dates[] = ReadingDate::fromSlot($year, $month, $slot);
            }
        }
        $series = $this->station->load($dates);
        $result['station'] = $series?->header();
        if ($series === null) {
            return $result;
        }
        $calendarMonth = $all->forCalendarMonth($month);
        foreach (Fields::ALL as $field) {
            /** @var array{years: list<array{year: int}>} $values */
            $values = $result[$field];
            foreach ($values['years'] as $index => $row) {
                $paired = $series->pairedMean($calendarMonth->forYear($row['year']), $field);
                $values['years'][$index] += [
                    'station_mean_tenths' => $paired['mean_tenths'],
                    'station_n' => $paired['n'],
                ];
            }
            $result[$field] = $values;
        }

        return $result;
    }

    /**
     * Vergleich mit der Wetterstation A15: das gewählte Jahr im Einzelnen, Monate und
     * Jahre als Abweichung, dazu die größten Abweichungen über alle Jahre.
     *
     * @return array<string, mixed>
     */
    public function station(int $year): array
    {
        $currentYear = (int) substr($this->today(), 0, 4);
        $dates = ReadingDate::range(
            ReadingDate::fromSlot(self::FIRST_YEAR, 1, 1),
            ReadingDate::fromSlot($currentYear, 12, ReadingDate::LAST_SLOT),
        );
        $series = $this->station->load($dates);

        return $series === null
            ? ['station' => null, 'year' => $year]
            : StationComparison::build($year, $dates, $this->readings->findSeries(), $series);
    }

    /**
     * Ergänzt die Slots einer Ansicht um die Werte der Station, falls eine eingetragen ist.
     *
     * @param array<string, mixed> $result mit `slots` als Liste von Zeilen mit `reading_date`
     * @param list<ReadingDate> $dates
     * @return array<string, mixed>
     */
    private function withStation(array $result, array $dates): array
    {
        $series = $this->station->load($dates);
        $result['station'] = $series?->header();
        if ($series !== null) {
            /** @var list<array{reading_date: string}> $slots */
            $slots = $result['slots'];
            $result['slots'] = $series->annotate($slots);
        }

        return $result;
    }

    /**
     * Jahreszeiten A7.
     *
     * @return array<string, mixed>
     */
    public function seasons(): array
    {
        return SeasonStatistics::build(
            $this->readings->findSeries(),
            $this->analysis->referencePeriod(),
            $this->analysis->completeness(),
            $this->today(),
        );
    }

    /**
     * Jahrzehnte A8.
     *
     * @return array<string, mixed>
     */
    public function decades(): array
    {
        return DecadeStatistics::build(
            $this->readings->findSeries(),
            $this->analysis->referencePeriod(),
            $this->analysis->completeness(),
            $this->today(),
        );
    }

    /**
     * Jahre vergleichen, A4.
     *
     * @param list<int> $years
     * @return array<string, mixed>
     */
    public function compareYears(array $years): array
    {
        return YearComparison::build(
            $years,
            $this->readings->findSeries(),
            $this->analysis->referencePeriod(),
            $this->analysis->completeness(),
            $this->today(),
        );
    }

    /**
     * Zeiträume vergleichen, A5.
     *
     * @return array<string, mixed>
     */
    public function comparePeriods(ReferencePeriod $a, ReferencePeriod $b): array
    {
        return PeriodComparison::build($a, $b, $this->readings->findSeries());
    }

    /**
     * Bausteine der Desktop-Übersicht (SPEC 6.4).
     *
     * @return array<string, mixed>
     */
    public function overview(): array
    {
        return OverviewStatistics::build(
            $this->readings->findSeries(),
            $this->analysis->referencePeriod(),
            $this->analysis->completeness(),
            $this->today(),
        );
    }

    /**
     * Heatmap A9.
     *
     * @return array<string, mixed>
     */
    public function heatmap(): array
    {
        return HeatmapStatistics::build(
            $this->readings->findSeries(),
            $this->analysis->referencePeriod(),
            $this->today(),
        );
    }

    /**
     * Verteilung A13.
     *
     * @return array<string, mixed>
     */
    public function distribution(): array
    {
        return DistributionStatistics::build($this->readings->findSeries());
    }

    /**
     * Vollständigkeit A14.
     *
     * @return array<string, mixed>
     */
    public function completeness(): array
    {
        return CompletenessStatistics::build(
            $this->readings->findSeries(),
            $this->analysis->completeness(),
            $this->today(),
        );
    }

    /**
     * Zahlentabelle T1 („months“), T2 („days“) oder T3 („years“).
     *
     * @param 'current'|'min'|'max' $field
     * @return array<string, mixed>
     */
    public function table(string $view, string $field, string $statistic, int $from, int $to): array
    {
        $all = $this->readings->findSeries();
        $period = $this->analysis->referencePeriod();
        $completeness = $this->analysis->completeness();
        $currentYear = (int) substr($this->today(), 0, 4);
        $head = [
            'view' => $view,
            'from' => $from,
            'to' => $to,
            // Das laufende Jahr ist als „läuft noch“ markiert (SPEC 7.1).
            'running_year' => $to === $currentYear ? $currentYear : null,
            'reference_period' => ['start_year' => $period->startYear, 'end_year' => $period->endYear],
        ];

        return match ($view) {
            'months' => [
                ...$head,
                'metric' => $field,
                'statistic' => $statistic,
                ...Tables::months($all, $field, $statistic, $from, $to, $period, $completeness),
            ],
            'days' => [...$head, 'metric' => $field, ...Tables::days($all, $field, $from, $to, $period)],
            default => [...$head, 'rows' => Tables::years($all, $from, $to, $completeness)],
        };
    }
}
