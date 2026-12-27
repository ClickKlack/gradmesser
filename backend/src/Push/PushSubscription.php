<?php

declare(strict_types=1);

namespace Gradmesser\Push;

/** Push-Anmeldung eines Geräts beim Push-Dienst seines Browsers. */
final readonly class PushSubscription
{
    public function __construct(
        public int $id,
        public int $deviceId,
        public string $endpoint,
        public string $publicKey,
        public string $authToken,
    ) {
    }
}
