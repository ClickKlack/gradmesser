<?php

declare(strict_types=1);

namespace Gradmesser\Clock;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Echte Uhrzeit in Europe/Berlin, unabhängig von der Zeitzone des Servers (SPEC 3.3).
 */
final class SystemClock implements Clock
{
    public function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone('Europe/Berlin'));
    }
}
