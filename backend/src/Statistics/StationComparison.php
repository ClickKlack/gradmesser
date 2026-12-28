<?php

declare(strict_types=1);

namespace Gradmesser\Statistics;

use Gradmesser\Calendar\ReadingDate;

/**
 * Vergleich mit der Wetterstation, A15 (SPEC 7.5). Abweichung = eigener Wert minus
 * Stationswert. Fehlt die vorige Ablesung, kann der eigene Wert einen längeren
 * Zeitraum abdecken als der der Station: Solche Stichtage werden gezeigt, zählen
 * aber weder für Mittel und Median noch für die größten Abweichungen.
 */
final class StationComparison
{
    public const LARGEST = 10;

    /**
     * @param list<ReadingDate> $dates alle Stichtage, über die verglichen wird
     * @return array<string, mixed>
     */
    public static function build(int $year, array $dates, ReadingSeries $own, StationSeries $station): array
    {
        $byDate = [];
        foreach ($own->readings as $reading) {
            $byDate[$reading->readingDate] = $reading;
        }
        $rows = [];
        foreach ($dates as $date) {
            $rows[] = self::row($date, $byDate, $station);
        }
        $counted = array_values(array_filter($rows, static fn (array $row): bool => !$row['previous_missing']));

        return [
            'station' => $station->header(),
            'year' => $year,
            'slots' => array_values(array_filter($rows, static fn (array $row): bool => $row['year'] === $year)),
            'months' => self::groups($counted, 'month', $year, range(1, 12)),
            'years' => self::groups(
                $counted,
                'year',
                null,
                array_values(array_unique(array_map(static fn (ReadingDate $date): int => $date->year, $dates))),
            ),
            'largest' => self::largest($counted),
        ];
    }

    /**
     * @param array<string, SlotReading> $byDate
     * @return array<string, mixed>
     */
    private static function row(ReadingDate $date, array $byDate, StationSeries $station): array
    {
        $key = $date->toDateString();
        $row = [
            'reading_date' => $key,
            'year' => $date->year,
            'month' => $date->month,
            'slot' => $date->slot,
            'previous_missing' => !isset($byDate[$date->previous()->toDateString()]),
        ];
        foreach (Fields::ALL as $field) {
            $value = ($byDate[$key] ?? null)?->values->get($field);
            $other = $station->value($key, $field);
            $row[$field . '_tenths'] = $value;
            $row['station_' . $field . '_tenths'] = $other;
            $row['anomaly_' . $field . '_tenths'] = $value === null || $other === null ? null : $value - $other;
        }

        return $row;
    }

    /**
     * Mittel und Median der Abweichung je Monat eines Jahres oder je Jahr. Jede
     * Gruppe erscheint, auch ohne Werte, damit die Tabelle vollständig ist.
     *
     * @param list<array<string, mixed>> $rows
     * @param 'month'|'year' $key
     * @param list<int> $keys alle Monate oder Jahre in Reihenfolge
     * @return list<array<string, mixed>>
     */
    private static function groups(array $rows, string $key, ?int $year, array $keys): array
    {
        $groups = array_fill_keys($keys, []);
        foreach ($rows as $row) {
            if ($year === null || $row['year'] === $year) {
                $groups[$row[$key]][] = $row;
            }
        }
        $result = [];
        foreach ($groups as $group => $members) {
            $entry = [$key => $group];
            foreach (Fields::ALL as $field) {
                $entry[$field] = self::summary(self::anomalies($members, $field));
            }
            $result[] = $entry;
        }

        return $result;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<int>
     */
    private static function anomalies(array $rows, string $field): array
    {
        $values = [];
        foreach ($rows as $row) {
            $anomaly = $row['anomaly_' . $field . '_tenths'];
            if (is_int($anomaly)) {
                $values[] = $anomaly;
            }
        }

        return $values;
    }

    /**
     * @param list<int> $values
     * @return array{mean_tenths: ?float, median_tenths: ?float, n: int}
     */
    private static function summary(array $values): array
    {
        return [
            'mean_tenths' => Descriptive::mean($values),
            'median_tenths' => Descriptive::median($values),
            'n' => count($values),
        ];
    }

    /**
     * Die größten Abweichungen nach Betrag, bei Gleichstand die frühere zuerst.
     *
     * @param list<array<string, mixed>> $rows
     * @return array<string, list<array<string, mixed>>>
     */
    private static function largest(array $rows): array
    {
        $largest = [];
        foreach (Fields::ALL as $field) {
            $entries = [];
            foreach ($rows as $row) {
                $anomaly = $row['anomaly_' . $field . '_tenths'];
                if (is_int($anomaly)) {
                    $entries[] = [
                        'reading_date' => $row['reading_date'],
                        'own_tenths' => $row[$field . '_tenths'],
                        'station_tenths' => $row['station_' . $field . '_tenths'],
                        'anomaly_tenths' => $anomaly,
                    ];
                }
            }
            usort(
                $entries,
                static fn (array $a, array $b): int => [abs($b['anomaly_tenths']), $a['reading_date']]
                    <=> [abs($a['anomaly_tenths']), $b['reading_date']],
            );
            $largest[$field] = array_slice($entries, 0, self::LARGEST);
        }

        return $largest;
    }
}
