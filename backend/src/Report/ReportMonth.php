<?php

declare(strict_types=1);

namespace Gradmesser\Report;

use DateTimeImmutable;
use DateTimeZone;
use Gradmesser\Bootstrap;

/** Monat aus „JJJJ-MM“ für Vorschau und Versand; ohne Angabe gilt der Vormonat. */
final class ReportMonth
{
    /**
     * @return array{int, int}|null Jahr und Monat, frühestens Januar 1979, spätestens der laufende Monat
     */
    public static function parse(mixed $value, DateTimeImmutable $now): ?array
    {
        $today = $now->setTimezone(new DateTimeZone(Bootstrap::TIMEZONE));
        if ($value === null) {
            $previous = $today->modify('first day of last month');

            return [(int) $previous->format('Y'), (int) $previous->format('n')];
        }
        if (!is_string($value) || preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/', $value, $match) !== 1) {
            return null;
        }
        $first = sprintf('%04d-01', ReportWorkbook::FIRST_YEAR);
        if ($value < $first || $value > $today->format('Y-m')) {
            return null;
        }

        return [(int) $match[1], (int) $match[2]];
    }
}
