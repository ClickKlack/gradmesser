<?php

declare(strict_types=1);

namespace Gradmesser\Auth;

use DateInterval;
use Gradmesser\Clock\Clock;
use Gradmesser\Repository\DeviceRepository;
use Gradmesser\Repository\UserRepository;

/**
 * Erkennt das Gerät am Token aus dem Cookie.
 */
final class DeviceAuthenticator
{
    /**
     * Nutzung wird höchstens stündlich vermerkt. Für „letzte Nutzung“ und die
     * Verlängerung um 400 Tage reicht das, und nicht jeder Aufruf schreibt.
     */
    private const TOUCH_INTERVAL = 'PT1H';

    public function __construct(
        private readonly DeviceRepository $devices,
        private readonly UserRepository $users,
        private readonly Clock $clock,
    ) {
    }

    public function authenticate(?string $token): ?Identity
    {
        if ($token === null || $token === '') {
            return null;
        }
        $now = $this->clock->now();
        $device = $this->devices->findByTokenHash(DeviceToken::hash($token));
        if ($device === null || !$device->isActiveAt($now)) {
            return null;
        }
        $user = $this->users->find($device->userId);
        if ($user === null) {
            return null;
        }
        $touchDue = $device->lastUsedAt === null
            || $device->lastUsedAt->add(new DateInterval(self::TOUCH_INTERVAL)) <= $now;
        if ($touchDue) {
            $expiresAt = DeviceIssuer::expiryFrom($now);
            $this->devices->touch($device->id, $now, $expiresAt);
            $device = new Device(
                $device->id,
                $device->userId,
                $device->label,
                $device->createdAt,
                $now,
                $expiresAt,
                null,
            );
        }

        return new Identity($user, $device);
    }

    public function signOut(Identity $identity): void
    {
        $this->devices->revoke($identity->device->id, $this->clock->now());
    }
}
