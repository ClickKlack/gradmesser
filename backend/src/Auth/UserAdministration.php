<?php

declare(strict_types=1);

namespace Gradmesser\Auth;

use Gradmesser\Repository\UserRepository;
use Gradmesser\Security\PasswordHasher;
use InvalidArgumentException;

/**
 * Legt Benutzer an. Nur über die Kommandozeile, weil es vor dem ersten Admin
 * noch niemanden gibt, der sich anmelden könnte.
 */
final class UserAdministration
{
    public const MIN_PASSWORD_LENGTH = 8;
    public const MAX_NAME_LENGTH = 60;

    public function __construct(
        private readonly UserRepository $users,
        private readonly PasswordHasher $hasher,
    ) {
    }

    public function create(string $displayName, Role $role, ?string $password): User
    {
        $displayName = trim($displayName);
        if ($displayName === '' || mb_strlen($displayName) > self::MAX_NAME_LENGTH) {
            throw new InvalidArgumentException(
                sprintf('Der Name muss 1 bis %d Zeichen lang sein.', self::MAX_NAME_LENGTH)
            );
        }
        if ($role === Role::Recorder && $password !== null) {
            throw new InvalidArgumentException('Ein recorder hat kein Passwort, er meldet sich per Code an.');
        }
        if ($role === Role::Admin && ($password === null || mb_strlen($password) < self::MIN_PASSWORD_LENGTH)) {
            throw new InvalidArgumentException(
                sprintf('Das Passwort für den Admin braucht mindestens %d Zeichen.', self::MIN_PASSWORD_LENGTH)
            );
        }

        return $this->users->insert(
            $displayName,
            $role,
            $password === null ? null : $this->hasher->hash($password),
        );
    }
}
