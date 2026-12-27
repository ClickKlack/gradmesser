<?php

declare(strict_types=1);

namespace Gradmesser\Statistics;

use Gradmesser\Calendar\ReadingDate;
use Gradmesser\Repository\ReadingRepository;
use Gradmesser\Settings\AnalysisSetting;

/**
 * Ein Stichtag mit Werten, Zeitraum und Vergleich über alle Jahre (A1, SPEC 7.3).
 */
final class ReadingDetailService
{
    public function __construct(
        private readonly ReadingRepository $readings,
        private readonly AnalysisSetting $analysis,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(ReadingDate $date): array
    {
        $reading = $this->readings->findByDate($date->toDateString());
        $previous = $date->previous();
        $slot = $this->readings->findSeries()->forSlot($date->month, $date->slot);

        return [
            'reading_date' => $date->toDateString(),
            'reading' => $reading === null ? null : [...$reading->toArray(), 'note' => $reading->note],
            'period' => [
                'start' => (new \DateTimeImmutable($previous->toDateString()))->modify('+1 day')->format('Y-m-d'),
                'end' => $date->toDateString(),
                // Fehlt die vorige Ablesung, decken NT und HT womöglich einen längeren Zeitraum ab (SPEC 4).
                'previous_missing' => $this->readings->findByDate($previous->toDateString()) === null,
            ],
            'figures' => SlotDetail::figures($date->year, $slot, $this->analysis->referencePeriod()),
            'years' => SlotDetail::years($slot),
        ];
    }
}
