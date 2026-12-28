<?php

declare(strict_types=1);

namespace Gradmesser\Statistics;

use DateTimeImmutable;
use DateTimeZone;
use Gradmesser\Bootstrap;
use Gradmesser\Clock\Clock;
use Gradmesser\Database\Timestamp;
use Gradmesser\Repository\CurrentWeatherRepository;
use Gradmesser\Repository\StationValueRepository;
use Gradmesser\Settings\StationSetting;

/**
 * Sammelt die gespeicherten Werte für das aktuelle Wetter (SPEC 7.5). Abgerufen
 * hat sie vorher der Cron; die Startseite fragt nie selbst beim DWD.
 */
final class CurrentWeatherService
{
    public function __construct(
        private readonly StationSetting $setting,
        private readonly StationValueRepository $daily,
        private readonly CurrentWeatherRepository $weather,
        private readonly Clock $clock,
    ) {
    }

    /**
     * @return ?array<string, mixed> NULL ohne eingetragene Station
     */
    public function current(): ?array
    {
        $id = $this->setting->id();
        if ($id === null) {
            return null;
        }
        $now = $this->clock->now();
        $zone = new DateTimeZone(Bootstrap::TIMEZONE);
        $today = $now->setTimezone($zone)->format('Y-m-d');
        $from = CurrentWeather::periodDays($today)[0];
        $report = $this->setting->weatherReportId();

        return CurrentWeather::build(
            $now,
            $this->setting->name(),
            $this->daily->dailyBetween($id->value, $from, $today),
            $this->weather->extremesSince($id->value, Timestamp::format(new DateTimeImmutable($from, $zone))),
            $this->weather->latestTemperature($id->value),
            $report === null ? null : $this->weather->latestReport($report->value),
        );
    }
}
