<?php

declare(strict_types=1);

namespace Gradmesser\Statistics;

use Gradmesser\Bootstrap;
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
        return MonthStatistics::build(
            $year,
            $month,
            $this->readings->findSeries(),
            $this->analysis->referencePeriod(),
            $this->analysis->completeness(),
            $this->today(),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function year(int $year): array
    {
        return YearStatistics::build(
            $year,
            $this->readings->findSeries(),
            $this->analysis->referencePeriod(),
            $this->analysis->completeness(),
            $this->today(),
        );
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
        return MonthOverYears::build(
            $month,
            $this->readings->findSeries(),
            $this->analysis->referencePeriod(),
            $this->analysis->completeness(),
            $this->today(),
        );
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
