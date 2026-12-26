<?php

declare(strict_types=1);

namespace Gradmesser\Import;

use Gradmesser\Calendar\ReadingDate;
use Gradmesser\Repository\StoredReading;

/**
 * Vergleicht die Datei mit der Datenbank und legt fest, was geschrieben wird (SPEC 10.2).
 */
final class ImportPlanner
{
    /**
     * @param list<ImportedReading> $readings aus der Excel-Liste, nach Datum sortiert
     * @param array<string, string> $times Stichtag => Uhrzeit vom Zettel
     * @param array<string, StoredReading> $existing Stichtag => gespeicherte Ablesung
     */
    public function plan(array $readings, array $times, array $existing): ImportPlan
    {
        $withTimes = array_map(
            static fn (ImportedReading $reading): ImportedReading
                => $reading->withReadingTime($times[$reading->date()] ?? null),
            $readings
        );

        $inserts = [];
        $updates = [];
        $deviations = [];
        $unchanged = 0;
        foreach ($withTimes as $reading) {
            $stored = $existing[$reading->date()] ?? null;
            if ($stored === null) {
                $inserts[] = $reading;
            } elseif (self::sameValues($reading, $stored)) {
                $unchanged++;
            } elseif ($stored->isProtectedFromImport()) {
                $deviations[] = [$reading, $stored];
            } else {
                $updates[] = $reading;
            }
        }

        $imported = array_flip(array_map(static fn (ImportedReading $reading): string => $reading->date(), $withTimes));

        return new ImportPlan(
            $withTimes,
            $inserts,
            $updates,
            $unchanged,
            $deviations,
            array_values(array_filter(
                array_keys($times),
                static fn (string $date): bool => !isset($imported[$date])
            )),
            self::gaps($withTimes, $imported),
        );
    }

    private static function sameValues(ImportedReading $reading, StoredReading $stored): bool
    {
        return $reading->currentTenths === $stored->currentTenths
            && $reading->minTenths === $stored->minTenths
            && $reading->maxTenths === $stored->maxTenths
            && $reading->readingTime === $stored->readingTime;
    }

    /**
     * @param list<ImportedReading> $readings
     * @param array<string, int> $imported
     * @return list<ReadingDate>
     */
    private static function gaps(array $readings, array $imported): array
    {
        if ($readings === []) {
            return [];
        }
        $range = ReadingDate::range($readings[0]->readingDate, $readings[count($readings) - 1]->readingDate);

        return array_values(array_filter(
            $range,
            static fn (ReadingDate $date): bool => !isset($imported[$date->toDateString()])
        ));
    }
}
