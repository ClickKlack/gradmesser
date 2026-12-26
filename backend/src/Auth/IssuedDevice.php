<?php

declare(strict_types=1);

namespace Gradmesser\Auth;

/**
 * Ergebnis einer Anmeldung. Das Token im Klartext gibt es nur hier, einmalig für das Cookie.
 */
final readonly class IssuedDevice
{
    public function __construct(
        public Identity $identity,
        public string $token,
    ) {
    }
}
