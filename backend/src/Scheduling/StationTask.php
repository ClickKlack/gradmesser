<?php

declare(strict_types=1);

namespace Gradmesser\Scheduling;

use DateTimeImmutable;
use Gradmesser\Settings\StationSetting;
use Gradmesser\Station\StationUpdater;
use Psr\Log\LoggerInterface;

/**
 * Wetterstation aktualisieren (SPEC 7.5 und 9a): täglich ab 05:00 recent/, einmal
 * im Jahr zusätzlich historical/. Fehlt das historische Archiv, etwa nach dem
 * Eintragen einer Station, holt der nächste Cronlauf es gleich nach.
 */
final class StationTask implements ScheduledTask
{
    private readonly DailySchedule $schedule;

    public function __construct(
        private readonly StationSetting $setting,
        private readonly StationUpdater $updater,
        private readonly LoggerInterface $logger,
    ) {
        $this->schedule = new DailySchedule('05:00');
    }

    public function name(): string
    {
        return 'station';
    }

    public function isLong(): bool
    {
        return true;
    }

    public function isDue(TaskState $state, DateTimeImmutable $now): bool
    {
        if ($this->setting->id() === null) {
            return false;
        }

        return $this->needsHistorical($now)
            ? $this->schedule->allowsAttempt($state, $now)
            : $this->schedule->isDue($state, $now);
    }

    public function run(DateTimeImmutable $now): void
    {
        $id = $this->setting->id();
        if ($id === null) {
            return;
        }
        $historical = $this->needsHistorical($now);
        $counts = $this->updater->update($id, $historical, DailySchedule::localDate($now));
        $this->logger->info('Wetterstation aktualisiert', [
            'station' => $id->value,
            'historical' => $historical,
            ...$counts,
        ]);
    }

    private function needsHistorical(DateTimeImmutable $now): bool
    {
        $id = $this->setting->id();
        $loaded = $id === null ? null : $this->setting->historicalLoadedOn($id);

        return $loaded === null || $loaded <= DailySchedule::localDate($now->modify('-1 year'));
    }
}
