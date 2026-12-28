<?php

declare(strict_types=1);

namespace Gradmesser\Scheduling;

use DateTimeImmutable;
use Gradmesser\Settings\StationSetting;
use Gradmesser\Station\CurrentWeatherUpdater;

/**
 * Aktuelles Wetter holen (SPEC 7.5 und 9a): etwa jede halbe Stunde, solange eine
 * Station eingetragen ist. Die Dateien sind klein; die Aufgabe zählt deshalb nicht
 * als lang. Nach einem Fehler versucht es der nächste fällige Lauf wieder.
 */
final class CurrentWeatherTask implements ScheduledTask
{
    /** 25 Minuten: Beim Cron im 15-Minuten-Takt ergibt das etwa jede halbe Stunde. */
    public const INTERVAL_SECONDS = 1500;

    public function __construct(
        private readonly StationSetting $setting,
        private readonly CurrentWeatherUpdater $updater,
    ) {
    }

    public function name(): string
    {
        return 'current_weather';
    }

    public function isLong(): bool
    {
        return false;
    }

    public function isDue(TaskState $state, DateTimeImmutable $now): bool
    {
        return $this->setting->id() !== null
            && ($state->lastStartedAt === null
                || $now->getTimestamp() - $state->lastStartedAt->getTimestamp() >= self::INTERVAL_SECONDS);
    }

    public function run(DateTimeImmutable $now): void
    {
        $id = $this->setting->id();
        if ($id !== null) {
            $this->updater->update($id, $this->setting->weatherReportId(), $now);
        }
    }
}
