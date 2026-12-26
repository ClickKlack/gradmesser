<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Auth;

use Gradmesser\Auth\IssuedDevice;
use Gradmesser\Auth\Role;
use Gradmesser\Tests\Support\Sql;

final class DeviceAuthenticatorTest extends AuthTestCase
{
    public function testKnownTokenGivesIdentity(): void
    {
        $issued = $this->pairedDevice();

        $identity = $this->authenticator()->authenticate($issued->token);

        self::assertNotNull($identity);
        self::assertSame('Vater', $identity->user->displayName);
        self::assertSame($issued->identity->device->id, $identity->device->id);
        self::assertFalse($identity->isAdmin());
    }

    /**
     * @return iterable<string, array{?string}>
     */
    public static function missingTokens(): iterable
    {
        yield 'kein Cookie' => [null];
        yield 'leer' => [''];
        yield 'unbekannt' => ['ffff'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('missingTokens')]
    public function testUnknownTokenGivesNothing(?string $token): void
    {
        $this->pairedDevice();

        self::assertNull($this->authenticator()->authenticate($token));
    }

    public function testRevokedDeviceHasNoAccess(): void
    {
        $issued = $this->pairedDevice();
        $this->devices->revoke($issued->identity->device->id, $this->clock->now());

        self::assertNull($this->authenticator()->authenticate($issued->token));
    }

    public function testDeviceUnusedFor400DaysExpires(): void
    {
        $issued = $this->pairedDevice();
        $this->clock->advance('+400 days');

        self::assertNull($this->authenticator()->authenticate($issued->token));
    }

    public function testUseExtendsPairing(): void
    {
        $issued = $this->pairedDevice();
        $this->clock->advance('+399 days');
        $intermediate = $this->authenticator()->authenticate($issued->token);
        self::assertNotNull($intermediate);

        $this->clock->advance('+399 days');
        $identity = $this->authenticator()->authenticate($issued->token);

        self::assertNotNull($identity);
        self::assertSame('2030-06-24', $identity->device->expiresAt->format('Y-m-d'));
        self::assertSame($this->clock->now()->getTimestamp(), $identity->device->lastUsedAt?->getTimestamp());
    }

    public function testUseIsRecordedAtMostHourly(): void
    {
        $issued = $this->pairedDevice();
        $this->clock->advance('+59 minutes');
        $this->authenticator()->authenticate($issued->token);
        $afterOneCall = $this->lastUsed();

        $this->clock->advance('+1 minute');
        $this->authenticator()->authenticate($issued->token);

        self::assertSame('2027-03-14T15:00:00Z', $afterOneCall);
        self::assertSame('2027-03-14T16:00:00Z', $this->lastUsed());
    }

    public function testDeviceWithoutLastUseIsTouched(): void
    {
        $issued = $this->pairedDevice();
        $this->pdo->exec('UPDATE devices SET last_used_at = NULL');

        $this->authenticator()->authenticate($issued->token);

        self::assertSame('2027-03-14T15:00:00Z', $this->lastUsed());
    }

    public function testDeviceOfDeletedUserHasNoAccess(): void
    {
        $issued = $this->pairedDevice();
        $this->pdo->exec('PRAGMA foreign_keys = OFF');
        $this->pdo->exec('DELETE FROM users');

        self::assertNull($this->authenticator()->authenticate($issued->token));
    }

    public function testSignOutRevokesOnlyThisDevice(): void
    {
        $first = $this->pairedDevice();
        $second = $this->pairedDevice();

        $this->authenticator()->signOut($first->identity);

        self::assertNull($this->authenticator()->authenticate($first->token));
        self::assertNotNull($this->authenticator()->authenticate($second->token));
    }

    private function pairedDevice(): IssuedDevice
    {
        $recorder = $this->users->findByRole(Role::Recorder)[0] ?? $this->createUser('Vater', Role::Recorder);
        $this->pairing()->createCode($recorder, null);

        return $this->pairing()->redeem('12345678', 'Handy');
    }

    private function lastUsed(): string
    {
        return (string) Sql::query($this->pdo, 'SELECT last_used_at FROM devices')->fetchColumn();
    }
}
