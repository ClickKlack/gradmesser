<?php

declare(strict_types=1);

namespace Gradmesser\Auth;

use Gradmesser\Clock\Clock;
use Gradmesser\Repository\DeviceRepository;
use Gradmesser\Repository\UserRepository;

/**
 * „Meine Geräte“ und die Geräteliste des Admins (SPEC 11).
 */
final class DeviceManagement
{
    public function __construct(
        private readonly DeviceRepository $devices,
        private readonly UserRepository $users,
        private readonly Clock $clock,
    ) {
    }

    /**
     * @return list<Device>
     */
    public function listOwn(Identity $identity): array
    {
        return $this->devices->findActive($identity->user->id, $this->clock->now());
    }

    public function rename(Identity $identity, int $deviceId, mixed $label): Device
    {
        $device = $this->ownDevice($identity, $deviceId);
        $label = DeviceLabel::normalize($label);
        $this->devices->rename($device->id, $label);

        return new Device(
            $device->id,
            $device->userId,
            $label,
            $device->createdAt,
            $device->lastUsedAt,
            $device->expiresAt,
            $device->revokedAt,
        );
    }

    /**
     * Entfernt ein anderes eigenes Gerät. Das aktuelle nicht, damit sich niemand aussperrt.
     */
    public function removeOwn(Identity $identity, int $deviceId): void
    {
        $device = $this->ownDevice($identity, $deviceId);
        $this->revoke($identity, $device);
    }

    /**
     * Alle aktiven Geräte mit ihren Benutzern, nur für den Admin.
     *
     * @return list<array{device: Device, user: User}>
     */
    public function listAll(): array
    {
        $entries = [];
        foreach ($this->devices->findActive(null, $this->clock->now()) as $device) {
            $user = $this->users->find($device->userId);
            if ($user !== null) {
                $entries[] = ['device' => $device, 'user' => $user];
            }
        }

        return $entries;
    }

    /**
     * Sperrt ein beliebiges Gerät, nur für den Admin. Sein eigenes aktuelles nicht;
     * dafür gibt es das Abmelden.
     */
    public function revokeAny(Identity $admin, int $deviceId): void
    {
        $device = $this->devices->find($deviceId);
        if ($device === null || !$device->isActiveAt($this->clock->now())) {
            throw new AuthException(AuthException::NOT_FOUND);
        }
        $this->revoke($admin, $device);
    }

    private function revoke(Identity $identity, Device $device): void
    {
        if ($device->id === $identity->device->id) {
            throw new AuthException(AuthException::CURRENT_DEVICE);
        }
        $this->devices->revoke($device->id, $this->clock->now());
    }

    private function ownDevice(Identity $identity, int $deviceId): Device
    {
        $device = $this->devices->find($deviceId);
        if (
            $device === null
            || $device->userId !== $identity->user->id
            || !$device->isActiveAt($this->clock->now())
        ) {
            throw new AuthException(AuthException::NOT_FOUND);
        }

        return $device;
    }
}
