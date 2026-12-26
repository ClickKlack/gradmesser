<?php

declare(strict_types=1);

namespace Gradmesser\Auth;

use DateTimeImmutable;

/**
 * Neu erzeugter Code. Den Klartext gibt es nur hier, in der Datenbank steht der Hash.
 */
final readonly class IssuedPairingCode
{
    public function __construct(
        public int $id,
        public string $code,
        public DateTimeImmutable $issuedAt,
        public DateTimeImmutable $expiresAt,
    ) {
    }
}
