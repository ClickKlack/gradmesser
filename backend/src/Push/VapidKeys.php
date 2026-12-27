<?php

declare(strict_types=1);

namespace Gradmesser\Push;

use Closure;
use Minishlink\WebPush\VAPID;
use RuntimeException;

/** Neues VAPID-Schlüsselpaar mit klarem Rückgabetyp. */
final class VapidKeys
{
    /**
     * @param (Closure(): array<mixed>)|null $generate nur im Test ersetzt
     * @return array{publicKey: string, privateKey: string}
     */
    public static function create(?Closure $generate = null): array
    {
        $keys = $generate === null ? VAPID::createVapidKeys() : $generate();
        $public = $keys['publicKey'] ?? null;
        $private = $keys['privateKey'] ?? null;
        if (!is_string($public) || !is_string($private)) {
            throw new RuntimeException('VAPID-Schlüssel ließen sich nicht erzeugen.');
        }

        return ['publicKey' => $public, 'privateKey' => $private];
    }
}
