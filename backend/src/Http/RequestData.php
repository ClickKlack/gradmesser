<?php

declare(strict_types=1);

namespace Gradmesser\Http;

use Gradmesser\Auth\Identity;
use LogicException;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Liest Felder und Angaben aus einer Anfrage, ohne dass jede Action das wiederholt.
 */
final class RequestData
{
    public static function field(ServerRequestInterface $request, string $name): mixed
    {
        $body = $request->getParsedBody();

        return is_array($body) ? ($body[$name] ?? null) : null;
    }

    /**
     * Nummer aus einem Pfad wie /devices/{id}; alles andere als eine positive Zahl gilt als unbekannt.
     */
    public static function id(string $value): ?int
    {
        return preg_match('/^[1-9]\d{0,9}$/', $value) === 1 ? (int) $value : null;
    }

    public static function clientIp(ServerRequestInterface $request): string
    {
        $ip = $request->getServerParams()['REMOTE_ADDR'] ?? null;

        return is_string($ip) && $ip !== '' ? $ip : 'unknown';
    }

    public static function identity(ServerRequestInterface $request): Identity
    {
        $identity = $request->getAttribute(Identity::class);
        if (!$identity instanceof Identity) {
            throw new LogicException('Route ohne AuthenticationMiddleware.');
        }

        return $identity;
    }

    /**
     * @return array{user: array{display_name: string, role: string}, device: array{id: int, label: string}}
     */
    public static function identityPayload(Identity $identity): array
    {
        return [
            'user' => ['display_name' => $identity->user->displayName, 'role' => $identity->user->role->value],
            'device' => ['id' => $identity->device->id, 'label' => $identity->device->label],
        ];
    }
}
