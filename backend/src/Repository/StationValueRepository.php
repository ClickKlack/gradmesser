<?php

declare(strict_types=1);

namespace Gradmesser\Repository;

use Gradmesser\Clock\Clock;
use Gradmesser\Database\Timestamp;
use PDO;

/**
 * Tages- und Stundenwerte der Wetterstation (SPEC 7.5). Werte aus recent/ sind
 * noch nicht endgültig geprüft; ein neuer Abruf überschreibt sie deshalb.
 */
final class StationValueRepository
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly Clock $clock,
    ) {
    }

    /**
     * @param iterable<array{value_date: string, max_tenths: ?int, min_tenths: ?int}> $values
     * @return int Anzahl geschriebener Tage
     */
    public function saveDaily(string $stationId, iterable $values): int
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO station_daily_values (station_id, value_date, max_tenths, min_tenths, updated_at)
             VALUES (?, ?, ?, ?, ?)
             ON CONFLICT (station_id, value_date) DO UPDATE SET max_tenths = excluded.max_tenths,
                min_tenths = excluded.min_tenths, updated_at = excluded.updated_at'
        );
        $now = Timestamp::format($this->clock->now());
        $count = 0;
        foreach ($values as $value) {
            $statement->execute([$stationId, $value['value_date'], $value['max_tenths'], $value['min_tenths'], $now]);
            $count++;
        }

        return $count;
    }

    /**
     * @param iterable<array{measured_at_utc: string, temperature_tenths: ?int}> $values
     * @return int Anzahl geschriebener Stunden
     */
    public function saveHourly(string $stationId, iterable $values): int
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO station_hourly_values (station_id, measured_at_utc, temperature_tenths, updated_at)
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
     * Ortszeit aller Ablesungen mit bekannter Uhrzeit; nur für diese Tage braucht
     * es Stundenwerte.
     *
     * @return list<array{reading_date: string, read_on: string, reading_time: string}>
     */
    public function readMoments(): array
    {
        $statement = $this->pdo->prepare(
            'SELECT reading_date, read_on, reading_time FROM readings
             WHERE read_on IS NOT NULL AND reading_time IS NOT NULL ORDER BY reading_date'
        );
        $statement->execute();
        /** @var list<array{reading_date: string, read_on: string, reading_time: string}> */
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Tageswerte einer Station von bis einschließlich.
     *
     * @return array<string, array{max: ?int, min: ?int}> Tag => Werte
     */
    public function dailyBetween(string $stationId, string $from, string $to): array
    {
        $statement = $this->pdo->prepare(
            'SELECT value_date, max_tenths, min_tenths FROM station_daily_values
             WHERE station_id = ? AND value_date BETWEEN ? AND ?'
        );
        $statement->execute([$stationId, $from, $to]);
        $days = [];
        /** @var array{value_date: string, max_tenths: ?int, min_tenths: ?int} $row */
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $days[$row['value_date']] = ['max' => $row['max_tenths'], 'min' => $row['min_tenths']];
        }

        return $days;
    }

    /**
     * Stundenwerte einer Station zu den genannten Zeitpunkten in UTC.
     *
     * @param list<string> $stamps
     * @return array<string, ?int> Zeitpunkt => Wert
     */
    public function hourlyAt(string $stationId, array $stamps): array
    {
        $hours = [];
        // SQLite begrenzt die Zahl der Platzhalter je Anweisung.
        foreach (array_chunk(array_values(array_unique($stamps)), 500) as $chunk) {
            $statement = $this->pdo->prepare(
                'SELECT measured_at_utc, temperature_tenths FROM station_hourly_values
                 WHERE station_id = ? AND measured_at_utc IN (' . implode(',', array_fill(0, count($chunk), '?')) . ')'
            );
            $statement->execute([$stationId, ...$chunk]);
            /** @var array{measured_at_utc: string, temperature_tenths: ?int} $row */
            foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $hours[$row['measured_at_utc']] = $row['temperature_tenths'];
            }
        }

        return $hours;
    }

    /**
     * @return array{daily: int, first_daily: ?string, last_daily: ?string, hourly: int}
     */
    public function summary(string $stationId): array
    {
        $daily = $this->pdo->prepare(
            'SELECT COUNT(*) AS count, MIN(value_date) AS first, MAX(value_date) AS last
             FROM station_daily_values WHERE station_id = ?'
        );
        $daily->execute([$stationId]);
        /** @var array{count: int, first: ?string, last: ?string} $days */
        $days = $daily->fetch(PDO::FETCH_ASSOC);
        $hourly = $this->pdo->prepare('SELECT COUNT(*) FROM station_hourly_values WHERE station_id = ?');
        $hourly->execute([$stationId]);

        return [
            'daily' => (int) $days['count'],
            'first_daily' => $days['first'],
            'last_daily' => $days['last'],
            'hourly' => (int) $hourly->fetchColumn(),
        ];
    }
}
