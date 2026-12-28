<?php

declare(strict_types=1);

namespace Gradmesser\Station;

use DateTimeImmutable;
use DateTimeZone;
use Gradmesser\Bootstrap;

/**
 * Die volle Stunde in UTC, die einer Ablesung in Ortszeit am nächsten liegt
 * (SPEC 7.5). So wird 17:00 Uhr im Winter zu 16:00 UTC, im Sommer zu 15:00 UTC.
 */
final class StationHour
{
    public static function nearest(string $readOn, string $readingTime): DateTimeImmutable
    {
        $local = new DateTimeImmutable($readOn . ' ' . $readingTime, new DateTimeZone(Bootstrap::TIMEZONE));
        $utc = $local->setTimezone(new DateTimeZone('UTC'));
        $hour = $utc->setTime((int) $utc->format('H'), 0);

        return (int) $utc->format('i') >= 30 ? $hour->modify('+1 hour') : $hour;
    }

    public static function format(DateTimeImmutable $hour): string
    {
        return $hour->format('Y-m-d\TH:00:00\Z');
    }
}
