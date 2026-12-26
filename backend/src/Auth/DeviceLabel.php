<?php

declare(strict_types=1);

namespace Gradmesser\Auth;

/**
 * Name eines Geräts, etwa „Handy“ oder „Computer“. Die Oberfläche schlägt ihn vor.
 */
final class DeviceLabel
{
    public const MAX_LENGTH = 40;

    public static function normalize(mixed $label): string
    {
        if (!is_string($label)) {
            throw new AuthException(AuthException::LABEL_INVALID);
        }
        $normalized = trim((string) preg_replace('/\s+/u', ' ', $label));
        if ($normalized === '' || mb_strlen($normalized) > self::MAX_LENGTH) {
            throw new AuthException(AuthException::LABEL_INVALID);
        }

        return $normalized;
    }
}
