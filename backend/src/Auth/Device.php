<?php

declare(strict_types=1);

namespace Gradmesser\Auth;

use DateTimeImmutable;

/**
 * Ein gekoppeltes Gerät. Das Token selbst kennt nur das Gerät, hier steht nur sein Hash.
 */
final readonly class Device
{
    public function __construct(
        public int $id,
        public int $userId,
        public string $label,
        public DateTimeImmutable $createdAt,
        public ?DateTimeImmutable $lastUsedAt,
        public DateTimeImmutable $expiresAt,
        public ?DateTimeImmutable $revokedAt,
    ) {
    }

    public function isActiveAt(DateTimeImmutable $now): bool
    {
        return $this->revokedAt === null && $this->expiresAt > $now;
    }
}
