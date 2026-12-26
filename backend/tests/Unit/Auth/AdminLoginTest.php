<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Auth;

use Gradmesser\Auth\AdminLogin;
use Gradmesser\Auth\AuthException;
use Gradmesser\Auth\Role;
use Gradmesser\Security\PasswordHasher;
use Gradmesser\Tests\Support\Sql;

final class AdminLoginTest extends AuthTestCase
{
    public function testCorrectPasswordGivesAdminDevice(): void
    {
        $this->createUser('Sohn', Role::Admin, self::PASSWORD);

        $issued = $this->adminLogin()->login(self::PASSWORD, 'Computer');

        self::assertTrue($issued->identity->isAdmin());
        self::assertSame('Computer', $issued->identity->device->label);
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function wrongPasswords(): iterable
    {
        yield 'falsch' => ['ein-anderes-passwort'];
        yield 'leer' => [''];
        yield 'kein Text' => [123];
        yield 'fehlt' => [null];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('wrongPasswords')]
    public function testWrongPasswordIsRejected(mixed $password): void
    {
        $this->createUser('Sohn', Role::Admin, self::PASSWORD);

        $this->expectException(AuthException::class);
        $this->expectExceptionMessage(AuthException::PASSWORD_INVALID);
        $this->adminLogin()->login($password, 'Computer');
    }

    public function testWithoutAdminNobodyLogsIn(): void
    {
        $this->createUser('Vater', Role::Recorder);

        $this->expectException(AuthException::class);
        $this->adminLogin()->login(self::PASSWORD, 'Computer');
    }

    public function testInvalidLabelIsRejected(): void
    {
        $this->createUser('Sohn', Role::Admin, self::PASSWORD);

        $this->expectExceptionMessage(AuthException::LABEL_INVALID);
        $this->adminLogin()->login(self::PASSWORD, null);
    }

    public function testOutdatedHashIsRenewed(): void
    {
        $this->createUser('Sohn', Role::Admin, self::PASSWORD);
        $before = (string) Sql::query($this->pdo, 'SELECT password_hash FROM users')->fetchColumn();
        $stronger = new AdminLogin($this->users, $this->issuer(), new PasswordHasher(['cost' => 5]), $this->clock);

        $stronger->login(self::PASSWORD, 'Computer');

        $after = (string) Sql::query($this->pdo, 'SELECT password_hash FROM users')->fetchColumn();
        self::assertNotSame($before, $after);
        self::assertStringStartsWith('$2y$05$', $after);
    }
}
