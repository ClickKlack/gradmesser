<?php

declare(strict_types=1);

namespace Gradmesser\Database;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Zeitpunkte in der Datenbank immer in UTC mit „Z“.
 *
 * Ortszeit wäre bei der Umstellung auf Winterzeit zweideutig (02:30 gibt es
 * dann zweimal). Stichtage sind davon nicht betroffen, sie sind reine Datumswerte.
 */
final class Timestamp
{
    public static function format(DateTimeImmutable $time): string
    {
        return $time->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
    }
}
