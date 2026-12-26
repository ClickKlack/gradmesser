<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Auth;

use Gradmesser\Auth\AuthException;
use Gradmesser\Auth\DeviceToken;
use Gradmesser\Auth\Role;
use Gradmesser\Tests\Support\Sql;

final class PairingServiceTest extends AuthTestCase
{
    public function testCodeHasEightDigitsAndExpiresAfter15Minutes(): void
    {
        $recorder = $this->createUser('Vater', Role::Recorder);

        $issued = $this->pairing()->createCode($recorder, null);

        self::assertSame('12345678', $issued->code);
        self::assertSame('2027-03-14T15:15:00+00:00', $issued->expiresAt->format('c'));
    }

    public function testCodeIsStoredOnlyAsHash(): void
    {
        $this->pairing()->createCode($this->createUser('Vater', Role::Recorder), null);

        $hash = (string) Sql::query($this->pdo, 'SELECT code_hash FROM pairing_codes')->fetchColumn();

        self::assertStringNotContainsString('12345678', $hash);
        self::assertTrue(password_verify('12345678', $hash));
    }

    public function testRedeemCreatesDeviceForCodeOwner(): void
    {
        $recorder = $this->createUser('Vater', Role::Recorder);
        $this->pairing()->createCode($recorder, null);

        $issued = $this->pairing()->redeem('1234 5678', '  Handy ');

        self::assertSame($recorder->id, $issued->identity->user->id);
        self::assertSame(Role::Recorder, $issued->identity->user->role);
        self::assertSame('Handy', $issued->identity->device->label);
        self::assertSame(64, strlen($issued->token));
        self::assertSame(
            DeviceToken::hash($issued->token),
            Sql::query($this->pdo, 'SELECT token_hash FROM devices')->fetchColumn(),
        );
        self::assertSame('2028-04-17', $issued->identity->device->expiresAt->format('Y-m-d'));
    }

    public function testCodeOfDeviceRecordsCreator(): void
    {
        $recorder = $this->createUser('Vater', Role::Recorder);
        $this->pairing()->createCode($recorder, null);
        $first = $this->pairing()->redeem('12345678', 'Handy');

        $this->pairing()->createCode($recorder, $first->identity->device);

        self::assertSame(
            [null, $first->identity->device->id],
            Sql::query($this->pdo, 'SELECT created_by_device_id FROM pairing_codes ORDER BY id')
                ->fetchAll(\PDO::FETCH_COLUMN),
        );
    }

    public function testCodeWorksOnlyOnce(): void
    {
        $this->pairing()->createCode($this->createUser('Vater', Role::Recorder), null);
        $this->pairing()->redeem('12345678', 'Handy');

        $this->expectInvalidCode();
        $this->pairing()->redeem('12345678', 'Computer');
    }

    public function testExpiredCodeIsRejected(): void
    {
        $this->pairing()->createCode($this->createUser('Vater', Role::Recorder), null);
        $this->clock->advance('+15 minutes');

        $this->expectInvalidCode();
        $this->pairing()->redeem('12345678', 'Handy');
    }

    public function testCodeJustBeforeExpiryWorks(): void
    {
        $this->pairing()->createCode($this->createUser('Vater', Role::Recorder), null);
        $this->clock->advance('+14 minutes 59 seconds');

        self::assertSame('Handy', $this->pairing()->redeem('12345678', 'Handy')->identity->device->label);
    }

    public function testNewCodeReplacesOldOne(): void
    {
        $recorder = $this->createUser('Vater', Role::Recorder);
        $this->pairing()->createCode($recorder, null);
        $this->random->useDigits([8, 7, 6, 5, 4, 3, 2, 1]);
        $this->pairing()->createCode($recorder, null);

        self::assertSame('Handy', $this->pairing()->redeem('87654321', 'Handy')->identity->device->label);
        $this->expectInvalidCode();
        $this->pairing()->redeem('12345678', 'Handy');
    }

    public function testCancelledCodeIsRejected(): void
    {
        $recorder = $this->createUser('Vater', Role::Recorder);
        $this->pairing()->createCode($recorder, null);
        $this->pairing()->cancelCode($recorder);

        $this->expectInvalidCode();
        $this->pairing()->redeem('12345678', 'Handy');
    }

    public function testCodesOfDifferentUsersAreKeptApart(): void
    {
        $first = $this->createUser('Vater', Role::Recorder);
        $second = $this->createUser('Mutter', Role::Recorder);
        $this->pairing()->createCode($first, null);
        $this->random->useDigits([9]);
        $this->pairing()->createCode($second, null);

        self::assertSame($second->id, $this->pairing()->redeem('99999999', 'Handy')->identity->user->id);
        self::assertSame($first->id, $this->pairing()->redeem('12345678', 'Handy')->identity->user->id);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function malformedCodes(): iterable
    {
        yield 'leer' => [''];
        yield 'zu kurz' => ['1234567'];
        yield 'zu lang' => ['123456789'];
        yield 'Buchstaben' => ['1234567a'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('malformedCodes')]
    public function testMalformedCodeIsRejected(string $code): void
    {
        $this->pairing()->createCode($this->createUser('Vater', Role::Recorder), null);

        $this->expectInvalidCode();
        $this->pairing()->redeem($code, 'Handy');
    }

    public function testNoCodeWhenFiveDevicesArePaired(): void
    {
        $recorder = $this->createUser('Vater', Role::Recorder);
        $this->pairFiveDevices($recorder);

        $this->expectException(AuthException::class);
        $this->expectExceptionMessage(AuthException::DEVICE_LIMIT_REACHED);
        $this->pairing()->createCode($recorder, null);
    }

    public function testLimitIsCheckedAgainWhenRedeeming(): void
    {
        $recorder = $this->createUser('Vater', Role::Recorder);
        for ($i = 0; $i < 4; $i++) {
            $this->pairing()->createCode($recorder, null);
            $this->pairing()->redeem('12345678', 'Handy');
        }
        $this->pairing()->createCode($recorder, null);
        // Zwischen Erzeugen und Einlösen kommt auf anderem Weg ein fünftes Gerät dazu.
        $this->issuer()->issue($recorder, 'Computer', $this->clock->now());

        try {
            $this->pairing()->redeem('12345678', 'Handy');
            self::fail('Sechstes Gerät angenommen');
        } catch (AuthException $exception) {
            self::assertSame(AuthException::DEVICE_LIMIT_REACHED, $exception->errorCode);
        }
        // Der Code bleibt gültig, damit nach dem Entfernen eines Geräts kein neuer nötig ist.
        $this->devices->revoke(1, $this->clock->now());
        self::assertSame('Handy', $this->pairing()->redeem('12345678', 'Handy')->identity->device->label);
    }

    public function testAdminHasNoDeviceLimit(): void
    {
        $admin = $this->createUser('Sohn', Role::Admin, self::PASSWORD);
        for ($i = 0; $i < 6; $i++) {
            $this->issuer()->issue($admin, 'Computer', $this->clock->now());
        }

        self::assertSame(8, strlen($this->pairing()->createCode($admin, null)->code));
    }

    public function testExpiredDevicesDoNotCountTowardsLimit(): void
    {
        $recorder = $this->createUser('Vater', Role::Recorder);
        $this->pairFiveDevices($recorder);
        $this->clock->advance('+401 days');
        $this->pairing()->createCode($recorder, null);

        self::assertSame('Handy', $this->pairing()->redeem('12345678', 'Handy')->identity->device->label);
    }

    public function testInvalidLabelIsRejectedBeforeCodeIsUsed(): void
    {
        $this->pairing()->createCode($this->createUser('Vater', Role::Recorder), null);

        try {
            $this->pairing()->redeem('12345678', str_repeat('x', 41));
            self::fail('Zu langer Name angenommen');
        } catch (AuthException $exception) {
            self::assertSame(AuthException::LABEL_INVALID, $exception->errorCode);
        }
        self::assertSame('Handy', $this->pairing()->redeem('12345678', 'Handy')->identity->device->label);
    }

    public function testCodeOfDeletedUserIsRejected(): void
    {
        $recorder = $this->createUser('Vater', Role::Recorder);
        $this->pairing()->createCode($recorder, null);
        $this->pdo->exec('PRAGMA foreign_keys = OFF');
        $this->pdo->exec('DELETE FROM users');

        $this->expectInvalidCode();
        $this->pairing()->redeem('12345678', 'Handy');
    }

    public function testStatusFollowsTheLatestCode(): void
    {
        $recorder = $this->createUser('Vater', Role::Recorder);
        self::assertSame(
            ['state' => 'none', 'id' => null, 'device_label' => null],
            $this->pairing()->status($recorder)->toArray(),
        );

        $issued = $this->pairing()->createCode($recorder, null);
        self::assertSame(
            ['state' => 'pending', 'id' => $issued->id, 'device_label' => null],
            $this->pairing()->status($recorder)->toArray(),
        );

        $this->pairing()->redeem('12345678', 'Computer');
        self::assertSame(
            ['state' => 'used', 'id' => $issued->id, 'device_label' => 'Computer'],
            $this->pairing()->status($recorder)->toArray(),
        );
    }

    public function testStatusOfCancelledAndExpiredCodes(): void
    {
        $recorder = $this->createUser('Vater', Role::Recorder);
        $this->pairing()->createCode($recorder, null);
        $this->pairing()->cancelCode($recorder);
        self::assertSame('cancelled', $this->pairing()->status($recorder)->state);

        $this->pairing()->createCode($recorder, null);
        $this->clock->advance('+15 minutes');
        self::assertSame('expired', $this->pairing()->status($recorder)->state);
    }

    public function testStatusOfOtherUserIsSeparate(): void
    {
        $first = $this->createUser('Vater', Role::Recorder);
        $second = $this->createUser('Mutter', Role::Recorder);
        $this->pairing()->createCode($first, null);

        self::assertSame('none', $this->pairing()->status($second)->state);
    }

    private function pairFiveDevices(\Gradmesser\Auth\User $recorder): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->pairing()->createCode($recorder, null);
            $this->pairing()->redeem('12345678', 'Handy');
        }
    }

    private function expectInvalidCode(): void
    {
        $this->expectException(AuthException::class);
        $this->expectExceptionMessage(AuthException::PAIRING_CODE_INVALID);
    }
}
