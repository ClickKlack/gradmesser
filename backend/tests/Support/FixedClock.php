<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Support;

use DateTimeImmutable;
use Gradmesser\Clock\Clock;

/**
 * Uhr mit fester Zeit für Tests.
 */
final class FixedClock implements Clock
{
    public function __construct(private DateTimeImmutable $now)
    {
    }

    public static function at(string $time): self
    {
        return new self(new DateTimeImmutable($time));
    }

    public function now(): DateTimeImmutable
    {
        return $this->now;
    }
}
