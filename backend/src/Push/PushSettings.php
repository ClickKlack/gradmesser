<?php

declare(strict_types=1);

namespace Gradmesser\Push;

/**
 * VAPID-Schlüssel aus der Konfiguration (SPEC 5.7). Der private Schlüssel
 * verlässt den Server nie; der öffentliche geht an die App.
 */
final readonly class PushSettings
{
    public function __construct(
        public string $publicKey,
        public string $privateKey,
        public string $subject,
    ) {
    }
}
