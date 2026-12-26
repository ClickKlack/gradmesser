<?php

declare(strict_types=1);

namespace Gradmesser\Statistics;

use Gradmesser\Bootstrap;
use Gradmesser\Clock\Clock;
use Gradmesser\Repository\ReadingRepository;

/**
 * Auswertungen A2 und A3 (SPEC 7.3). Rechnet immer über die ganze Reihe, weil
 * Referenz und Vorjahr außerhalb des gewählten Zeitraums liegen.
 */
final class StatisticsService
{
    /** Beginn der Aufzeichnungen (SPEC 1). */
    public const FIRST_YEAR = 1979;

    public function __construct(
        private readonly ReadingRepository $readings,
        private readonly Clock $clock,
        private readonly Completeness $completeness,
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
            ReferencePeriod::default(),
            $this->completeness,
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
            ReferencePeriod::default(),
            $this->completeness,
            $this->today(),
        );
    }
}
