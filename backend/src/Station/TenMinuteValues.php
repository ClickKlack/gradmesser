<?php

declare(strict_types=1);

namespace Gradmesser\Station;

use DateTimeImmutable;
use DateTimeZone;
use Generator;

/**
 * Zehnminutenwerte aus 10_minutes/…/now/ in Zehntelgrad (SPEC 7.5). Die Zeitstempel
 * der Zehnminutenwerte liegen beim DWD in UTC und bezeichnen das Ende des Intervalls.
 */
final class TenMinuteValues
{
    /**
     * @return Generator<int, array{measured_at_utc: string, temperature_tenths: ?int}>
     */
    public static function temperatures(DwdArchive $archive): Generator
    {
        foreach ($archive->rows() as $row) {
            $stamp = self::stamp($row['MESS_DATUM'] ?? '');
            if ($stamp !== null) {
                yield ['measured_at_utc' => $stamp, 'temperature_tenths' => StationValues::tenths($row['TT_10'] ?? '')];
            }
        }
    }

    /**
     * @return Generator<int, array{measured_at_utc: string, max_tenths: ?int, min_tenths: ?int}>
     */
    public static function extremes(DwdArchive $archive): Generator
    {
        foreach ($archive->rows() as $row) {
            $stamp = self::stamp($row['MESS_DATUM'] ?? '');
            if ($stamp !== null) {
                yield [
                    'measured_at_utc' => $stamp,
                    'max_tenths' => StationValues::tenths($row['TX_10'] ?? ''),
                    'min_tenths' => StationValues::tenths($row['TN_10'] ?? ''),
                ];
            }
        }
    }

    /** „202612281950“ wird „2026-12-28T19:50:00Z“, Unlesbares NULL. */
    private static function stamp(string $value): ?string
    {
        $time = DateTimeImmutable::createFromFormat('!YmdHi', $value, new DateTimeZone('UTC'));

        return $time !== false && $time->format('YmdHi') === $value ? $time->format('Y-m-d\TH:i:00\Z') : null;
    }
}
