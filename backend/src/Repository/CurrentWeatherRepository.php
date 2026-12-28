<?php

declare(strict_types=1);

namespace Gradmesser\Repository;

use Gradmesser\Clock\Clock;
use Gradmesser\Database\Timestamp;
use PDO;

/**
 * Zehnminutenwerte der Station und Wettermeldungen für das aktuelle Wetter
 * (SPEC 7.5). Beide sind nur wenige Tage nötig und werden danach gelöscht.
 */
final class CurrentWeatherRepository
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly Clock $clock,
    ) {
    }

    /**
     * @param iterable<array{measured_at_utc: string, temperature_tenths: ?int}> $values
     * @return int Anzahl geschriebener Zeitpunkte
     */
    public function saveTemperatures(string $stationId, iterable $values): int
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO station_ten_minute_values (station_id, measured_at_utc, temperature_tenths, updated_at)
             VALUES (?, ?, ?, ?)
             ON CONFLICT (station_id, measured_at_utc) DO UPDATE SET
                temperature_tenths = excluded.temperature_tenths, updated_at = excluded.updated_at'
        );
        $now = Timestamp::format($this->clock->now());
        $count = 0;
        foreach ($values as $value) {
            $statement->execute([$stationId, $value['measured_at_utc'], $value['temperature_tenths'], $now]);
            $count++;
        }

        return $count;
    }

    /**
     * @param iterable<array{measured_at_utc: string, max_tenths: ?int, min_tenths: ?int}> $values
     * @return int Anzahl geschriebener Zeitpunkte
     */
    public function saveExtremes(string $stationId, iterable $values): int
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO station_ten_minute_values (station_id, measured_at_utc, max_tenths, min_tenths, updated_at)
             VALUES (?, ?, ?, ?, ?)
             ON CONFLICT (station_id, measured_at_utc) DO UPDATE SET max_tenths = excluded.max_tenths,
                min_tenths = excluded.min_tenths, updated_at = excluded.updated_at'
        );
        $now = Timestamp::format($this->clock->now());
        $count = 0;
        foreach ($values as $value) {
            $statement->execute(
                [$stationId, $value['measured_at_utc'], $value['max_tenths'], $value['min_tenths'], $now],
            );
            $count++;
        }

        return $count;
    }

    /**
     * @param iterable<array{observed_at_utc: string, present_weather: ?int}> $reports
     * @return int Anzahl geschriebener Meldungen
     */
    public function saveReports(string $weatherReportId, iterable $reports): int
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO weather_reports (weather_report_id, observed_at_utc, present_weather, updated_at)
             VALUES (?, ?, ?, ?)
             ON CONFLICT (weather_report_id, observed_at_utc) DO UPDATE SET
                present_weather = excluded.present_weather, updated_at = excluded.updated_at'
        );
        $now = Timestamp::format($this->clock->now());
        $count = 0;
        foreach ($reports as $report) {
            $statement->execute([$weatherReportId, $report['observed_at_utc'], $report['present_weather'], $now]);
            $count++;
        }

        return $count;
    }

    /** Löscht Zehnminutenwerte und Meldungen vor dem Zeitpunkt (UTC). */
    public function pruneBefore(string $utc): void
    {
        $this->pdo->prepare('DELETE FROM station_ten_minute_values WHERE measured_at_utc < ?')->execute([$utc]);
        $this->pdo->prepare('DELETE FROM weather_reports WHERE observed_at_utc < ?')->execute([$utc]);
    }

    /**
     * Jüngste gemessene Lufttemperatur der Station.
     *
     * @return ?array{measured_at_utc: string, temperature_tenths: int}
     */
    public function latestTemperature(string $stationId): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT measured_at_utc, temperature_tenths FROM station_ten_minute_values
             WHERE station_id = ? AND temperature_tenths IS NOT NULL ORDER BY measured_at_utc DESC LIMIT 1'
        );
        $statement->execute([$stationId]);
        /** @var array{measured_at_utc: string, temperature_tenths: int}|false $row */
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $row;
    }

    /**
     * Extreme der Station ab dem Zeitpunkt (UTC), ältere zuerst.
     *
     * @return list<array{measured_at_utc: string, max_tenths: ?int, min_tenths: ?int}>
     */
    public function extremesSince(string $stationId, string $fromUtc): array
    {
        $statement = $this->pdo->prepare(
            'SELECT measured_at_utc, max_tenths, min_tenths FROM station_ten_minute_values
             WHERE station_id = ? AND measured_at_utc >= ? ORDER BY measured_at_utc'
        );
        $statement->execute([$stationId, $fromUtc]);
        /** @var list<array{measured_at_utc: string, max_tenths: ?int, min_tenths: ?int}> */
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Jüngste Meldung mit Wettercode.
     *
     * @return ?array{observed_at_utc: string, present_weather: int}
     */
    public function latestReport(string $weatherReportId): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT observed_at_utc, present_weather FROM weather_reports
             WHERE weather_report_id = ? AND present_weather IS NOT NULL ORDER BY observed_at_utc DESC LIMIT 1'
        );
        $statement->execute([$weatherReportId]);
        /** @var array{observed_at_utc: string, present_weather: int}|false $row */
        $row = $statement->fetch(PDO::FETCH_ASSOC);

        return $row === false ? null : $row;
    }
}
