<?php

declare(strict_types=1);

namespace Gradmesser\Station;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Liest den Wettercode aus einer Wettermeldung des DWD (weather_reports/poi, SPEC 7.5).
 * Die Datei hat drei Kopfzeilen: englische Namen, Einheiten, deutsche Namen. Danach
 * folgt je Stunde eine Zeile mit Datum und Uhrzeit in UTC; Fehlwerte stehen als „---“.
 */
final class WeatherReports
{
    private const COLUMN = 'present_weather';
    private const HEADER_LINES = 3;
    /** Größter Code der DWD-Zuordnung „present_weather“ (31 = Böen). */
    public const LAST_CODE = 31;

    /**
     * @return list<array{observed_at_utc: string, present_weather: ?int}>
     */
    public static function parse(string $csv): array
    {
        $lines = preg_split('/\r?\n/', trim($csv)) ?: [];
        $column = array_search(self::COLUMN, explode(';', $lines[0] ?? ''), true);
        if ($column === false) {
            throw new StationException('In der Wettermeldung des DWD fehlt die Spalte present_weather.');
        }
        $reports = [];
        foreach (array_slice($lines, self::HEADER_LINES) as $line) {
            $fields = explode(';', $line);
            $time = DateTimeImmutable::createFromFormat(
                '!d.m.y H:i',
                $fields[0] . ' ' . ($fields[1] ?? ''),
                new DateTimeZone('UTC'),
            );
            if ($time === false || !isset($fields[$column])) {
                continue;
            }
            $reports[] = [
                'observed_at_utc' => $time->format('Y-m-d\TH:i:00\Z'),
                'present_weather' => self::code(trim($fields[$column])),
            ];
        }

        return $reports;
    }

    private static function code(string $value): ?int
    {
        return preg_match('/^\d{1,2}$/', $value) === 1 && (int) $value >= 1 && (int) $value <= self::LAST_CODE
            ? (int) $value
            : null;
    }
}
