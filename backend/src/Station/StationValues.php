<?php

declare(strict_types=1);

namespace Gradmesser\Station;

use DateTimeImmutable;
use DateTimeZone;
use Generator;

/**
 * Macht aus den Zeilen eines DWD-Archivs Tages- und Stundenwerte in Zehntelgrad
 * (SPEC 7.5). Gespeichert wird nur ab 1979, dem Beginn der eigenen Reihe.
 */
final class StationValues
{
    public const FIRST_DATE = '1979-01-01';
    /** Fehlwert laut DWD-Format, auch als „-999.0“. */
    private const MISSING_TENTHS = -9990;

    /**
     * @return Generator<int, array{value_date: string, max_tenths: ?int, min_tenths: ?int}>
     */
    public static function daily(DwdArchive $archive): Generator
    {
        foreach ($archive->rows() as $row) {
            $date = self::date($row['MESS_DATUM'] ?? '');
            if ($date === null || $date < self::FIRST_DATE) {
                continue;
            }
            yield [
                'value_date' => $date,
                'max_tenths' => self::tenths($row['TXK'] ?? ''),
                'min_tenths' => self::tenths($row['TNK'] ?? ''),
            ];
        }
    }

    /**
     * Stundenwerte nur an den gewünschten Tagen (UTC). Ohne bekannten Zeitbezug
     * fällt ein Wert weg: kein Vergleich ist besser als ein falscher.
     *
     * @param array<string, true> $utcDates Tage als „YYYY-MM-DD“
     * @return Generator<int, array{measured_at_utc: string, temperature_tenths: ?int}>
     */
    public static function hourly(DwdArchive $archive, array $utcDates): Generator
    {
        $references = $archive->timeReferences('TT_TU');
        $localDays = self::withNeighbours($utcDates);
        foreach ($archive->rows() as $row) {
            $stamp = $row['MESS_DATUM'] ?? '';
            if (preg_match('/^\d{10}$/', $stamp) !== 1 || !isset($localDays[substr($stamp, 0, 8)])) {
                continue;
            }
            $offset = self::offset($references, substr($stamp, 0, 8));
            $time = DateTimeImmutable::createFromFormat('!YmdH', $stamp, new DateTimeZone('UTC'));
            if ($offset === null || $time === false) {
                continue;
            }
            $utc = $time->modify('-' . $offset . ' hours');
            if (isset($utcDates[$utc->format('Y-m-d')])) {
                yield [
                    'measured_at_utc' => $utc->format('Y-m-d\TH:00:00\Z'),
                    'temperature_tenths' => self::tenths($row['TT_TU'] ?? ''),
                ];
            }
        }
    }

    /** „-3.7“ wird -37, Fehlwerte und Unlesbares werden NULL. */
    public static function tenths(string $value): ?int
    {
        if (preg_match('/^(-?)(\d+)(?:\.(\d))?$/', $value, $match) !== 1) {
            return null;
        }
        $tenths = (int) $match[2] * 10 + (int) ($match[3] ?? 0);
        $tenths = $match[1] === '-' ? -$tenths : $tenths;

        return $tenths === self::MISSING_TENTHS ? null : $tenths;
    }

    private static function date(string $stamp): ?string
    {
        $date = DateTimeImmutable::createFromFormat('!Ymd', $stamp);

        return $date !== false && $date->format('Ymd') === $stamp ? $date->format('Y-m-d') : null;
    }

    /**
     * @param list<array{from: string, to: string, offset_hours: ?int}> $references
     */
    private static function offset(array $references, string $day): ?int
    {
        foreach ($references as $reference) {
            if ($day >= $reference['from'] && ($reference['to'] === '' || $day <= $reference['to'])) {
                return $reference['offset_hours'];
            }
        }

        return null;
    }

    /**
     * Eine Stunde MEZ kann auf den UTC-Vortag fallen; deshalb auch die Nachbartage
     * als Tage der Datei zulassen und erst nach dem Umrechnen genau prüfen.
     *
     * @param array<string, true> $utcDates
     * @return array<array-key, true> Tage als „YYYYMMDD“; PHP macht daraus ganzzahlige Schlüssel
     */
    private static function withNeighbours(array $utcDates): array
    {
        $days = [];
        foreach (array_keys($utcDates) as $date) {
            $day = new DateTimeImmutable($date);
            foreach (['-1 day', '+0 days', '+1 day'] as $shift) {
                $days[$day->modify($shift)->format('Ymd')] = true;
            }
        }

        return $days;
    }
}
