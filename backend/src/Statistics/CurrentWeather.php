<?php

declare(strict_types=1);

namespace Gradmesser\Statistics;

use DateTimeImmutable;
use DateTimeZone;
use Gradmesser\Bootstrap;
use Gradmesser\Calendar\ReadingDate;

/**
 * Das aktuelle Wetter für die Startseite (SPEC 7.5): Temperatur jetzt, Tief und Hoch
 * der Station im laufenden Zeitraum seit dem letzten Stichtag und der Wettercode.
 * Werte älter als drei Stunden zeigt die App nicht mehr als aktuell an.
 */
final class CurrentWeather
{
    public const MAX_AGE_SECONDS = 10800;
    /**
     * Mitte Deutschlands. Für Tag oder Nacht beim Wettersymbol genügt das; Sonnenauf-
     * und -untergang weichen dadurch höchstens etwa eine halbe Stunde ab.
     */
    private const LATITUDE = 51.0;
    private const LONGITUDE = 10.5;

    /**
     * Tage des laufenden Zeitraums bis heute: ab dem Tag nach dem letzten Stichtag,
     * wie beim Vergleich je Stichtag. Ist heute Stichtag, gehört heute noch dazu.
     *
     * @return non-empty-list<string>
     */
    public static function periodDays(string $today): array
    {
        $day = new DateTimeImmutable(StationSeries::periodStart(ReadingDate::onOrAfter($today)));
        $days = [];
        do {
            $days[] = $day->format('Y-m-d');
            $day = $day->modify('+1 day');
        } while ($day->format('Y-m-d') <= $today);

        return $days;
    }

    /**
     * @param array<string, array{max: ?int, min: ?int}> $daily Tageswerte im Zeitraum
     * @param list<array{measured_at_utc: string, max_tenths: ?int, min_tenths: ?int}> $tenMinutes Extreme im Zeitraum
     * @param ?array{measured_at_utc: string, temperature_tenths: int} $temperature jüngste Temperatur
     * @param ?array{observed_at_utc: string, present_weather: int} $report jüngste Wettermeldung
     * @return array{
     *     station_name: ?string,
     *     temperature: ?array{tenths: int, measured_at: string},
     *     period: ?array{from: string, min_tenths: ?int, max_tenths: ?int},
     *     weather: ?array{code: int, is_day: bool, observed_at: string}
     * }
     */
    public static function build(
        DateTimeImmutable $now,
        ?string $stationName,
        array $daily,
        array $tenMinutes,
        ?array $temperature,
        ?array $report,
    ): array {
        $today = self::localDate($now);

        return [
            'station_name' => $stationName,
            'temperature' => $temperature === null || self::isStale($temperature['measured_at_utc'], $now)
                ? null
                : ['tenths' => $temperature['temperature_tenths'], 'measured_at' => $temperature['measured_at_utc']],
            'period' => self::period(self::periodDays($today), $today, $daily, self::byLocalDay($tenMinutes)),
            'weather' => $report === null || self::isStale($report['observed_at_utc'], $now) ? null : [
                'code' => $report['present_weather'],
                'is_day' => self::isDay($now),
                'observed_at' => $report['observed_at_utc'],
            ],
        ];
    }

    /**
     * Je Messgröße das Extrem über alle Tage. Tageswerte gehen vor, sie sind geprüft;
     * sonst zählen die Zehnminutenwerte des Tages. Fehlt ein vergangener Tag ganz,
     * gibt es kein Extrem, denn es könnte gerade an diesem Tag gelegen haben. Heute
     * darf noch fehlen, etwa kurz nach Mitternacht.
     *
     * @param non-empty-list<string> $days
     * @param array<string, array{max: ?int, min: ?int}> $daily
     * @param array<string, array{max: ?int, min: ?int}> $local
     * @return ?array{from: string, min_tenths: ?int, max_tenths: ?int}
     */
    private static function period(array $days, string $today, array $daily, array $local): ?array
    {
        $extremes = [];
        foreach (['min', 'max'] as $field) {
            $values = [];
            foreach ($days as $day) {
                $value = $daily[$day][$field] ?? $local[$day][$field] ?? null;
                if ($value !== null) {
                    $values[] = $value;
                } elseif ($day < $today) {
                    $values = [];
                    break;
                }
            }
            $extremes[$field] = $values === [] ? null : ($field === 'min' ? min($values) : max($values));
        }
        if ($extremes['min'] === null && $extremes['max'] === null) {
            return null;
        }

        return ['from' => $days[0], 'min_tenths' => $extremes['min'], 'max_tenths' => $extremes['max']];
    }

    /**
     * @param list<array{measured_at_utc: string, max_tenths: ?int, min_tenths: ?int}> $tenMinutes
     * @return array<string, array{max: ?int, min: ?int}> Ortstag => Extreme
     */
    private static function byLocalDay(array $tenMinutes): array
    {
        $days = [];
        foreach ($tenMinutes as $row) {
            $day = self::localDate(new DateTimeImmutable($row['measured_at_utc']));
            $current = $days[$day] ?? ['max' => null, 'min' => null];
            $days[$day] = [
                'max' => self::pick($current['max'], $row['max_tenths'], 'max'),
                'min' => self::pick($current['min'], $row['min_tenths'], 'min'),
            ];
        }

        return $days;
    }

    /**
     * @param 'min'|'max' $field
     */
    private static function pick(?int $current, ?int $value, string $field): ?int
    {
        if ($current === null || $value === null) {
            return $current ?? $value;
        }

        return $field === 'min' ? min($current, $value) : max($current, $value);
    }

    private static function isStale(string $utc, DateTimeImmutable $now): bool
    {
        return $now->getTimestamp() - (new DateTimeImmutable($utc))->getTimestamp() > self::MAX_AGE_SECONDS;
    }

    private static function isDay(DateTimeImmutable $now): bool
    {
        $noon = new DateTimeImmutable(self::localDate($now) . ' 12:00', new DateTimeZone(Bootstrap::TIMEZONE));
        $sun = date_sun_info($noon->getTimestamp(), self::LATITUDE, self::LONGITUDE);

        return $now->getTimestamp() >= $sun['sunrise'] && $now->getTimestamp() < $sun['sunset'];
    }

    private static function localDate(DateTimeImmutable $time): string
    {
        return $time->setTimezone(new DateTimeZone(Bootstrap::TIMEZONE))->format('Y-m-d');
    }
}
