<?php

declare(strict_types=1);

namespace Gradmesser\Capture;

use DateTimeZone;
use Gradmesser\Bootstrap;
use Gradmesser\Calendar\DueDates;
use Gradmesser\Calendar\ReadingDate;
use Gradmesser\Calendar\TargetTime;
use Gradmesser\Clock\Clock;
use Gradmesser\Repository\ReadingRepository;
use Gradmesser\Repository\SettingsRepository;
use Gradmesser\Repository\StoredReading;

/**
 * Stand für den Startbildschirm: offene Stichtage, Richtwert, letzte Ablesung (SPEC 5.1).
 */
final class DueStatusService
{
    public const TARGET_TIME_KEY = 'target_time';

    public function __construct(
        private readonly Clock $clock,
        private readonly ReadingRepository $readings,
        private readonly SettingsRepository $settings,
    ) {
    }

    /**
     * @return array{today: string, target_time: string, due_today: ?string, overdue: list<string>,
     *     next: string, last_reading: ?array<string, mixed>}
     */
    public function status(): array
    {
        // Der Tag hängt an der deutschen Ortszeit, nicht an der Zeitzone des Servers.
        $today = $this->clock->now()->setTimezone(new DateTimeZone(Bootstrap::TIMEZONE))->format('Y-m-d');
        $due = DueDates::compute($today, $this->readings->findDatesBetween(DueDates::windowStart($today), $today));

        return [
            'today' => $today,
            'target_time' => $this->targetTime()->toString(),
            'due_today' => $due->dueToday?->toDateString(),
            'overdue' => array_map(static fn (ReadingDate $date): string => $date->toDateString(), $due->overdue),
            'next' => $due->next->toDateString(),
            'last_reading' => self::lastReading($this->readings->findLatest()),
        ];
    }

    private function targetTime(): TargetTime
    {
        return TargetTime::fromString($this->settings->get(self::TARGET_TIME_KEY) ?? TargetTime::DEFAULT);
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
            'reading_time' => $reading->readingTime,
            'current_tenths' => $reading->currentTenths,
            'min_tenths' => $reading->minTenths,
            'max_tenths' => $reading->maxTenths,
        ];
    }
}
