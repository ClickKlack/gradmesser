<?php

declare(strict_types=1);

namespace Gradmesser\Auth;

use Gradmesser\Security\RandomSource;

/**
 * Token im Cookie eines Geräts. 256 Bit Zufall, daher genügt SHA-256 als Hash:
 * Raten ist aussichtslos, und der Hash lässt sich direkt in der Datenbank suchen.
 */
final class DeviceToken
{
    private const BYTES = 32;

    public static function generate(RandomSource $random): string
    {
        return bin2hex($random->bytes(self::BYTES));
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}
