<?php

declare(strict_types=1);

namespace Gradmesser\Auth;

/**
 * Wer eine Anfrage stellt: Benutzer und das Gerät, über das er angemeldet ist.
 */
final readonly class Identity
{
    public function __construct(
        public User $user,
        public Device $device,
    ) {
    }

    public function isAdmin(): bool
    {
        return $this->user->role === Role::Admin;
    }
}
