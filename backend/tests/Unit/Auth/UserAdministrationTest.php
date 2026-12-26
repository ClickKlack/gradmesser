<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Auth;

use Gradmesser\Auth\Role;
use InvalidArgumentException;

final class UserAdministrationTest extends AuthTestCase
{
    public function testCreatesRecorderWithoutPassword(): void
    {
        $user = $this->createUser('  Vater  ', Role::Recorder);

        self::assertSame('Vater', $user->displayName);
        self::assertNull($user->passwordHash);
        self::assertEquals($user, $this->users->find($user->id));
    }

    public function testCreatesAdminWithHashedPassword(): void
    {
        $user = $this->createUser('Sohn', Role::Admin, self::PASSWORD);

        self::assertNotNull($user->passwordHash);
        self::assertTrue(password_verify(self::PASSWORD, $user->passwordHash));
    }

    public function testAdminPasswordWithEightCharactersIsEnough(): void
    {
        self::assertSame(Role::Admin, $this->createUser('Sohn', Role::Admin, 'acht-zei')->role);
    }

    /**
     * @return iterable<string, array{string, Role, ?string, string}>
     */
    public static function invalidUsers(): iterable
    {
        yield 'leerer Name' => ['  ', Role::Recorder, null, 'Name'];
        yield 'zu langer Name' => [str_repeat('x', 61), Role::Recorder, null, 'Name'];
        yield 'recorder mit Passwort' => ['Vater', Role::Recorder, 'ein-langes-passwort', 'kein Passwort'];
        yield 'Admin ohne Passwort' => ['Sohn', Role::Admin, null, 'mindestens 8'];
        yield 'Admin mit kurzem Passwort' => ['Sohn', Role::Admin, 'sieben-', 'mindestens 8'];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('invalidUsers')]
    public function testInvalidUserIsRejected(string $name, Role $role, ?string $password, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        $this->createUser($name, $role, $password);
    }

    public function testUnknownUserIsNull(): void
    {
        self::assertNull($this->users->find(42));
    }
}
