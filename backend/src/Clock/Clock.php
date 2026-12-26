<?php

declare(strict_types=1);

namespace Gradmesser\Clock;

use DateTimeImmutable;

/**
 * Quelle der aktuellen Zeit. Als Abhängigkeit, damit Tests keine echte Uhr brauchen.
 */
interface Clock
{
    public function now(): DateTimeImmutable;
}
