<?php

declare(strict_types=1);

namespace Gradmesser\Auth;

use DateInterval;
use DateTimeImmutable;
use Gradmesser\Repository\DeviceRepository;
use Gradmesser\Security\RandomSource;

/**
 * Legt ein neues Gerät mit frischem Token an. Gemeinsam für Kopplung und Admin-Anmeldung.
 */
final class DeviceIssuer
{
    /** Gültigkeit einer Kopplung, verlängert sich bei jeder Nutzung (SPEC 11). */
    public const LIFETIME = 'P400D';

    public function __construct(
        private readonly DeviceRepository $devices,
        private readonly RandomSource $random,
    ) {
    }

    public function issue(User $user, string $label, DateTimeImmutable $now): IssuedDevice
    {
        $token = DeviceToken::generate($this->random);
        $device = $this->devices->insert(
            $user->id,
            DeviceToken::hash($token),
            $label,
            $now,
            self::expiryFrom($now),
        );

        return new IssuedDevice(new Identity($user, $device), $token);
    }

    public static function expiryFrom(DateTimeImmutable $now): DateTimeImmutable
    {
        return $now->add(new DateInterval(self::LIFETIME));
    }
}
