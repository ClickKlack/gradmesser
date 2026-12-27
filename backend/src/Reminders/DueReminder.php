<?php

declare(strict_types=1);

namespace Gradmesser\Reminders;

use DateTimeImmutable;

/**
 * Eine fällige Erinnerung mit dem Zeitpunkt, bis zu dem sie noch Sinn ergibt.
 * Bei before sind leadMinutes die Minuten bis zur Ablesezeit, aufgerundet.
 */
final readonly class DueReminder
{
    public function __construct(
        public string $kind,
        public string $readingDate,
        public DateTimeImmutable $expiresAt,
        public ?int $leadMinutes,
    ) {
    }
}
