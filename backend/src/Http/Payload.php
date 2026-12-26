<?php

declare(strict_types=1);

namespace Gradmesser\Http;

use Gradmesser\Auth\AuthException;
use Gradmesser\Auth\Device;
use Gradmesser\Auth\IssuedPairingCode;
use Gradmesser\Auth\User;
use Gradmesser\Database\Timestamp;

/**
 * Einheitliche Antwortformen der Schnittstelle für Geräte und Codes.
 */
final class Payload
{
    private const ERROR_STATUS = [
        AuthException::NOT_FOUND => 404,
        AuthException::FORBIDDEN => 403,
        AuthException::CURRENT_DEVICE => 409,
        AuthException::DEVICE_LIMIT_REACHED => 409,
        AuthException::LABEL_INVALID => 422,
        AuthException::PAIRING_CODE_INVALID => 422,
        AuthException::PASSWORD_INVALID => 401,
    ];

    /**
     * @return array{id: int, code: string, expires_at: string, expires_in_seconds: int}
     */
    public static function issuedCode(IssuedPairingCode $issued): array
    {
        return [
            'id' => $issued->id,
            'code' => $issued->code,
            'expires_at' => Timestamp::format($issued->expiresAt),
            // Die Restzeit zählt die Oberfläche ab hier, unabhängig von einer falsch gehenden Geräteuhr.
            'expires_in_seconds' => $issued->expiresAt->getTimestamp() - $issued->issuedAt->getTimestamp(),
        ];
    }

    /**
     * @return array{id: int, label: string, created_at: string, last_used_at: ?string, current: bool}
     */
    public static function device(Device $device, int $currentDeviceId): array
    {
        return [
            'id' => $device->id,
            'label' => $device->label,
            'created_at' => Timestamp::format($device->createdAt),
            'last_used_at' => $device->lastUsedAt === null ? null : Timestamp::format($device->lastUsedAt),
            'current' => $device->id === $currentDeviceId,
        ];
    }

    /**
     * @return array{display_name: string, role: string}
     */
    public static function user(User $user): array
    {
        return ['display_name' => $user->displayName, 'role' => $user->role->value];
    }

    public static function errorStatus(AuthException $exception): int
    {
        return self::ERROR_STATUS[$exception->errorCode] ?? 400;
    }
}
