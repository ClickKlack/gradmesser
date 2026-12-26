<?php

declare(strict_types=1);

namespace Gradmesser\Scheduling;

use DateTimeImmutable;

/**
 * Bisheriger Stand einer geplanten Aufgabe, Zeitpunkte in UTC.
 */
final readonly class TaskState
{
    public function __construct(
        public string $name,
        public ?DateTimeImmutable $lastStartedAt = null,
        public ?DateTimeImmutable $lastSuccessAt = null,
        public ?DateTimeImmutable $lastFailureAt = null,
        public int $failuresToday = 0,
        public ?string $lastError = null,
    ) {
    }

    public static function never(string $name): self
    {
        return new self($name);
    }
}
