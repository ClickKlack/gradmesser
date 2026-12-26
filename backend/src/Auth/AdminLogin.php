<?php

declare(strict_types=1);

namespace Gradmesser\Auth;

use Gradmesser\Clock\Clock;
use Gradmesser\Repository\UserRepository;
use Gradmesser\Security\PasswordHasher;

/**
 * Anmeldung des Admins mit Passwort. Danach ist sein Browser ein Gerät wie jedes andere.
 */
final class AdminLogin
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly DeviceIssuer $issuer,
        private readonly PasswordHasher $hasher,
        private readonly Clock $clock,
    ) {
    }

    public function login(mixed $password, mixed $label): IssuedDevice
    {
        $label = DeviceLabel::normalize($label);
        if (!is_string($password) || $password === '') {
            throw new AuthException(AuthException::PASSWORD_INVALID);
        }
        foreach ($this->users->findByRole(Role::Admin) as $admin) {
            if ($admin->passwordHash === null || !$this->hasher->verify($password, $admin->passwordHash)) {
                continue;
            }
            if ($this->hasher->needsRehash($admin->passwordHash)) {
                $this->users->updatePasswordHash($admin->id, $this->hasher->hash($password));
            }

            return $this->issuer->issue($admin, $label, $this->clock->now());
        }
        throw new AuthException(AuthException::PASSWORD_INVALID);
    }
}
