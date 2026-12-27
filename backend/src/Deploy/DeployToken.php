<?php

declare(strict_types=1);

namespace Gradmesser\Deploy;

use Gradmesser\Security\RandomSource;

/**
 * Schlüssel, mit dem das Deployskript den Server steuert (SPEC 13.7). Auf dem
 * Server steht nur der Hash; ein hoch zufälliger Schlüssel braucht kein langsames
 * Passwortverfahren.
 */
final class DeployToken
{
    /** 256 Bit. */
    public const BYTES = 32;

    public static function generate(RandomSource $random): string
    {
        return bin2hex($random->bytes(self::BYTES));
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    public static function matches(string $token, string $expectedHash): bool
    {
        return hash_equals($expectedHash, self::hash($token));
    }
}
