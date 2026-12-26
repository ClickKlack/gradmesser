<?php

declare(strict_types=1);

namespace Gradmesser\Capture;

use DateTimeZone;
use Gradmesser\Bootstrap;
use Gradmesser\Calendar\DueDates;
use Gradmesser\Calendar\ReadingDate;
use Gradmesser\Clock\Clock;
use Gradmesser\Repository\ReadingRepository;
use Gradmesser\Repository\StoredReading;
use Gradmesser\Settings\TargetTimeSetting;

/**
 * Stand für den Startbildschirm: offene Stichtage, Ablesezeit, letzte Ablesung (SPEC 5.1).
 */
final class DueStatusService
{
    public function __construct(
        private readonly Clock $clock,
        private readonly ReadingRepository $readings,
        private readonly TargetTimeSetting $targetTime,
    ) {
    }

    /**
     * @return array{today: string, target_time: string,
     *     open: ?array{reading_date: string, state: string, window_end: string},
     *     missed: list<string>, next: string, last_reading: ?array<string, mixed>, recorded: list<string>}
     */
    public function status(): array
    {
        // Der Tag hängt an der deutschen Ortszeit, nicht an der Zeitzone des Servers.
        $today = $this->clock->now()->setTimezone(new DateTimeZone(Bootstrap::TIMEZONE))->format('Y-m-d');
        // Ab der Mitte vor dem Stichtag zählt schon der kommende Stichtag; er liegt dann nach heute.
        $until = max($today, ReadingDate::forReadDay($today)->toDateString());
        $recorded = $this->readings->findDatesBetween(DueDates::windowStart($today), $until);
        $due = DueDates::compute($today, $recorded);
        $open = $due->currentOpen ? [
            'reading_date' => $due->current->toDateString(),
            'state' => $due->state(),
            'window_end' => $due->current->windowEnd(),
        ] : null;

        return [
            'today' => $today,
            'target_time' => $this->targetTime->get()->toString(),
            'open' => $open,
            'missed' => array_map(static fn (ReadingDate $date): string => $date->toDateString(), $due->missed),
            'next' => $due->next()->toDateString(),
            'last_reading' => self::lastReading($this->readings->findLatest()),
            // Damit die App ohne Netz selbst ausrechnen kann, was offen ist (SPEC 5.6).
            'recorded' => $recorded,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function lastReading(?StoredReading $reading): ?array
    {
        if ($reading === null) {
            return null;
        }

        return [
            'reading_date' => $reading->readingDate,
            'read_on' => $reading->readOn,
            'reading_time' => $reading->readingTime,
            'current_tenths' => $reading->currentTenths,
            'min_tenths' => $reading->minTenths,
            'max_tenths' => $reading->maxTenths,
        ];
    }
}
