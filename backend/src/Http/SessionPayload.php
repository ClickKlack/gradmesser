<?php

declare(strict_types=1);

namespace Gradmesser\Http;

use Gradmesser\Auth\Identity;
use Gradmesser\Config\Config;

/**
 * Antwort auf Anmeldung, Kopplung und GET /session: wer angemeldet ist und wie
 * die App sich nennt. Der Untertitel geht nur an Angemeldete, weil er
 * persönliche Angaben enthalten darf.
 */
final class SessionPayload
{
    public function __construct(private readonly Config $config)
    {
    }

    /**
     * @return array{
     *     user: array{display_name: string, role: string},
     *     device: array{id: int, label: string},
     *     app: array{subtitle: ?string}
     * }
     */
    public function for(Identity $identity): array
    {
        return [
            'user' => ['display_name' => $identity->user->displayName, 'role' => $identity->user->role->value],
            'device' => ['id' => $identity->device->id, 'label' => $identity->device->label],
            'app' => ['subtitle' => $this->config->subtitle()],
        ];
    }
}
