<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Auth;

use Gradmesser\Auth\AuthException;
use Gradmesser\Auth\DeviceManagement;
use Gradmesser\Auth\Identity;
use Gradmesser\Auth\Role;
use Gradmesser\Auth\User;

final class DeviceManagementTest extends AuthTestCase
{
    private User $recorder;
    private Identity $phone;
    private Identity $computer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->recorder = $this->createUser('Vater', Role::Recorder);
        $this->phone = $this->issuer()->issue($this->recorder, 'Handy', $this->clock->now())->identity;
        $this->clock->advance('+2 hours');
        $this->computer = $this->issuer()->issue($this->recorder, 'Computer', $this->clock->now())->identity;
    }

    public function testListsOwnActiveDevicesLatestFirst(): void
    {
        $other = $this->createUser('Mutter', Role::Recorder);
        $this->issuer()->issue($other, 'Fremd', $this->clock->now());
        $revoked = $this->issuer()->issue($this->recorder, 'Alt', $this->clock->now())->identity;
        $this->devices->revoke($revoked->device->id, $this->clock->now());

        $labels = array_map(fn ($device) => $device->label, $this->management()->listOwn($this->phone));

        self::assertSame(['Computer', 'Handy'], $labels);
    }

    public function testRenamesOwnDevice(): void
    {
        $renamed = $this->management()->rename($this->phone, $this->computer->device->id, ' Laptop ');

        self::assertSame('Laptop', $renamed->label);
        self::assertSame('Laptop', $this->devices->find($this->computer->device->id)?->label);
    }

    public function testCurrentDeviceMayBeRenamed(): void
    {
        $renamed = $this->management()->rename($this->phone, $this->phone->device->id, 'Mein Handy');

        self::assertSame('Mein Handy', $renamed->label);
    }

    public function testRenameRejectsInvalidLabel(): void
    {
        $this->expectExceptionMessage(AuthException::LABEL_INVALID);

        $this->management()->rename($this->phone, $this->computer->device->id, '');
    }

    public function testRemovesOtherOwnDevice(): void
    {
        $this->management()->removeOwn($this->phone, $this->computer->device->id);

        self::assertCount(1, $this->management()->listOwn($this->phone));
    }

    public function testCurrentDeviceCannotBeRemoved(): void
    {
        $this->expectExceptionMessage(AuthException::CURRENT_DEVICE);

        $this->management()->removeOwn($this->phone, $this->phone->device->id);
    }

    public function testForeignUnknownAndRemovedDevicesAreNotFound(): void
    {
        $other = $this->createUser('Mutter', Role::Recorder);
        $foreign = $this->issuer()->issue($other, 'Fremd', $this->clock->now())->identity;
        $this->devices->revoke($this->computer->device->id, $this->clock->now());

        foreach ([$foreign->device->id, 999, $this->computer->device->id] as $deviceId) {
            try {
                $this->management()->rename($this->phone, $deviceId, 'Neu');
                self::fail('Gerät ' . $deviceId . ' angenommen');
            } catch (AuthException $exception) {
                self::assertSame(AuthException::NOT_FOUND, $exception->errorCode);
            }
        }
    }

    public function testExpiredDeviceIsNotFound(): void
    {
        $this->clock->advance('+401 days');

        $this->expectExceptionMessage(AuthException::NOT_FOUND);
        $this->management()->removeOwn($this->computer, $this->phone->device->id);
    }

    public function testAdminSeesAllDevicesWithUsers(): void
    {
        $admin = $this->createUser('Sohn', Role::Admin, self::PASSWORD);
        $this->issuer()->issue($admin, 'PC', $this->clock->now());

        $entries = $this->management()->listAll();

        self::assertCount(3, $entries);
        self::assertSame(['Sohn', 'Vater', 'Vater'], array_map(fn ($entry) => $entry['user']->displayName, $entries));
    }

    public function testDevicesOfDeletedUsersAreLeftOut(): void
    {
        $this->pdo->exec('PRAGMA foreign_keys = OFF');
        $this->pdo->exec('DELETE FROM users');

        self::assertSame([], $this->management()->listAll());
    }

    public function testAdminRevokesAnyDeviceButNotHisCurrent(): void
    {
        $admin = $this->createUser('Sohn', Role::Admin, self::PASSWORD);
        $adminDevice = $this->issuer()->issue($admin, 'PC', $this->clock->now())->identity;

        $this->management()->revokeAny($adminDevice, $this->phone->device->id);
        self::assertNull($this->authenticator()->authenticate('x'));
        self::assertCount(1, $this->management()->listOwn($this->computer));

        $this->expectExceptionMessage(AuthException::CURRENT_DEVICE);
        $this->management()->revokeAny($adminDevice, $adminDevice->device->id);
    }

    public function testRevokingUnknownOrRevokedDeviceIsNotFound(): void
    {
        $this->devices->revoke($this->computer->device->id, $this->clock->now());

        $this->expectExceptionMessage(AuthException::NOT_FOUND);
        $this->management()->revokeAny($this->phone, $this->computer->device->id);
    }

    private function management(): DeviceManagement
    {
        return new DeviceManagement($this->devices, $this->users, $this->clock);
    }
}
