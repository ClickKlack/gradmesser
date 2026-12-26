<?php

declare(strict_types=1);

namespace Gradmesser\Import;

use Gradmesser\Calendar\ReadingDate;
use InvalidArgumentException;

/**
 * Ablesezeiten vom Zettel aus einer CSV-Datei mit den Spalten reading_date und reading_time (SPEC 10.4).
 */
final class ReadingTimes
{
    private const HEADER = 'reading_date,reading_time';

    /**
     * @return array<string, string> Stichtag (YYYY-MM-DD) => Uhrzeit (HH:MM)
     * @throws ImportException
     */
    public static function parse(string $csv): array
    {
        $lines = preg_split('/\R/u', self::withoutBom($csv)) ?: [];
        if (trim($lines[0] ?? '') !== self::HEADER) {
            throw new ImportException(['Uhrzeiten: erste Zeile muss „' . self::HEADER . '“ lauten.']);
        }

        $times = [];
        $problems = [];
        foreach (array_slice($lines, 1, null, true) as $index => $line) {
            if (trim($line) === '') {
                continue;
            }
            $problem = self::addLine($times, trim($line));
            if ($problem !== null) {
                $problems[] = 'Uhrzeiten, Zeile ' . ($index + 1) . ': ' . $problem;
            }
        }
        if ($problems !== []) {
            throw new ImportException($problems);
        }
        ksort($times);

        return $times;
    }

    /**
     * @param array<string, string> $times
     */
    private static function addLine(array &$times, string $line): ?string
    {
        $fields = explode(',', $line);
        if (count($fields) !== 2) {
            return 'zwei Spalten erwartet.';
        }
        [$date, $time] = array_map('trim', $fields);
        try {
            ReadingDate::fromDate($date);
        } catch (InvalidArgumentException $exception) {
            return $exception->getMessage() . '.';
        }
        if (preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time) !== 1) {
            return 'Uhrzeit „' . $time . '“ ist nicht im Format HH:MM.';
        }
        if (isset($times[$date])) {
            return 'Stichtag ' . $date . ' doppelt.';
        }
        $times[$date] = $time;

        return null;
    }

    private static function withoutBom(string $csv): string
    {
        return str_starts_with($csv, "\u{FEFF}") ? substr($csv, 3) : $csv;
    }
}
