<?php

declare(strict_types=1);

namespace Gradmesser\Auth;

use RuntimeException;

/**
 * Anmeldung oder Kopplung abgelehnt. Der Code ist englisch und geht an die
 * Oberfläche, die den deutschen Text dazu kennt (SPEC 12).
 */
final class AuthException extends RuntimeException
{
    public const PAIRING_CODE_INVALID = 'pairing_code_invalid';
    public const DEVICE_LIMIT_REACHED = 'device_limit_reached';
    public const PASSWORD_INVALID = 'password_invalid';
    public const LABEL_INVALID = 'label_invalid';
    public const NOT_FOUND = 'not_found';
    public const CURRENT_DEVICE = 'current_device';
    public const FORBIDDEN = 'forbidden';

    public function __construct(public readonly string $errorCode)
    {
        parent::__construct($errorCode);
    }
}
