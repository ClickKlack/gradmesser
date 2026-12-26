<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Scheduling;

use DateTimeImmutable;
use Gradmesser\Scheduling\ScheduledTask;
use Gradmesser\Scheduling\TaskState;
use RuntimeException;

/** Aufgabe für Tests, die mitzählt und auf Wunsch scheitert. */
final class FakeTask implements ScheduledTask
{
    public int $runs = 0;
    public ?DateTimeImmutable $ranAt = null;
    public ?TaskState $seenState = null;

    public function __construct(
        private readonly string $name,
        private readonly bool $long,
        private readonly bool $due,
        private readonly ?string $fails,
    ) {
    }

    public function name(): string
    {
        return $this->name;
    }

    public function isLong(): bool
    {
        return $this->long;
    }

    public function isDue(TaskState $state, DateTimeImmutable $now): bool
    {
        $this->seenState = $state;

        return $this->due;
    }

    public function run(DateTimeImmutable $now): void
    {
        $this->runs++;
        $this->ranAt = $now;
        if ($this->fails !== null) {
            throw new RuntimeException($this->fails);
        }
    }
}
