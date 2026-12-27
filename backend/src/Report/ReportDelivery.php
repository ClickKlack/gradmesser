<?php

declare(strict_types=1);

namespace Gradmesser\Report;

use DateTimeImmutable;

/** Stand des Monatsversands für einen Monat und Empfänger (SPEC 9.2). */
final readonly class ReportDelivery
{
    public const SENT = 'sent';
    public const FAILED = 'failed';

    public function __construct(
        public int $year,
        public int $month,
        public string $status,
        public int $attempts,
        public ?string $lastError,
        public ?DateTimeImmutable $sentAt,
        public DateTimeImmutable $updatedAt,
    ) {
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'year' => $this->year,
            'month' => $this->month,
            'status' => $this->status,
            'attempts' => $this->attempts,
            'last_error' => $this->lastError,
            'sent_at' => $this->sentAt?->format('Y-m-d\TH:i:s\Z'),
            'updated_at' => $this->updatedAt->format('Y-m-d\TH:i:s\Z'),
        ];
    }
}
