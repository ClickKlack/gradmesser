<?php

declare(strict_types=1);

namespace Gradmesser\Scheduling;

use DateTimeImmutable;
use Gradmesser\Report\ReportDeliveryService;

/**
 * Monatsversand prüfen (SPEC 9a), täglich ab 07:00 Uhr. Die Grenzen für
 * Wiederholungen stehen im Dienst (SPEC 9.2: ein Versuch pro Tag, höchstens fünf).
 */
final class ReportDeliveryTask implements ScheduledTask
{
    public function __construct(private readonly ReportDeliveryService $deliveries)
    {
    }

    public function name(): string
    {
        return 'report';
    }

    /** Liste bauen und Mail senden dauert; nicht zusammen mit der Sicherung in einem Lauf. */
    public function isLong(): bool
    {
        return true;
    }

    public function isDue(TaskState $state, DateTimeImmutable $now): bool
    {
        return $this->deliveries->due($now) !== null;
    }

    public function run(DateTimeImmutable $now): void
    {
        $this->deliveries->run($now);
    }
}
