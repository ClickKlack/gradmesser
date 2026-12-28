<?php

declare(strict_types=1);

namespace Gradmesser\Statistics;

use Gradmesser\Calendar\ReadingDate;
use Gradmesser\Repository\StationValueRepository;
use Gradmesser\Settings\StationSetting;

/**
 * Lädt die Werte der eingetragenen Station für bestimmte Stichtage. Es liest nur die
 * eigene Datenbank: Ist der DWD nicht erreichbar, fehlen höchstens neue Werte.
 */
final class StationSeriesLoader
{
    public function __construct(
        private readonly StationSetting $setting,
        private readonly StationValueRepository $values,
    ) {
    }

    /**
     * @param list<ReadingDate> $dates
     * @return ?StationSeries null, wenn keine Station eingetragen ist
     */
    public function load(array $dates): ?StationSeries
    {
        $id = $this->setting->id();
        if ($id === null) {
            return null;
        }
        $wanted = [];
        foreach ($dates as $date) {
            $wanted[$date->toDateString()] = $date;
        }
        $moments = [];
        foreach ($this->values->readMoments() as $moment) {
            if (isset($wanted[$moment['reading_date']])) {
                $moments[$moment['reading_date']] = $moment;
            }
        }
        $hours = StationSeries::hours($moments);
        $daily = $dates === [] ? [] : $this->values->dailyBetween(
            $id->value,
            min(array_map(StationSeries::periodStart(...), $dates)),
            max(array_keys($wanted)),
        );

        return StationSeries::build(
            $id->value,
            $this->setting->name(),
            $dates,
            $daily,
            $hours,
            $this->values->hourlyAt($id->value, array_values($hours)),
        );
    }
}
