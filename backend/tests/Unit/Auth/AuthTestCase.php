<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Auth;

use Gradmesser\Auth\AdminLogin;
use Gradmesser\Auth\DeviceAuthenticator;
use Gradmesser\Auth\DeviceIssuer;
use Gradmesser\Auth\PairingService;
use Gradmesser\Auth\Role;
use Gradmesser\Auth\User;
use Gradmesser\Auth\UserAdministration;
use Gradmesser\Repository\DeviceRepository;
use Gradmesser\Repository\PairingCodeRepository;
use Gradmesser\Repository\TransactionRunner;
use Gradmesser\Repository\UserRepository;
use Gradmesser\Tests\Support\AppHarness;
use Gradmesser\Tests\Support\FixedClock;
use Gradmesser\Tests\Support\SequenceRandomSource;
use Gradmesser\Tests\Support\TestDatabase;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Gemeinsamer Aufbau: echte Repositories gegen SQLite im Speicher.
 */
abstract class AuthTestCase extends TestCase
{
    protected const NOW = '2027-03-14T15:00:00Z';
    protected const PASSWORD = 'ein-langes-testpasswort';

    protected PDO $pdo;
    protected FixedClock $clock;
    protected SequenceRandomSource $random;
    protected UserRepository $users;
    protected DeviceRepository $devices;
    protected PairingCodeRepository $codes;

    protected function setUp(): void
    {
        $this->pdo = TestDatabase::create();
        $this->clock = FixedClock::at(self::NOW);
        $this->random = new SequenceRandomSource();
        $this->users = new UserRepository($this->pdo, $this->clock);
        $this->devices = new DeviceRepository($this->pdo);
        $this->codes = new PairingCodeRepository($this->pdo);
    }

    protected function pairing(): PairingService
    {
        return new PairingService(
            $this->codes,
            $this->devices,
            $this->users,
            $this->issuer(),
            new TransactionRunner($this->pdo),
            $this->random,
            AppHarness::fastHasher(),
            $this->clock,
        );
    }

    protected function issuer(): DeviceIssuer
    {
        return new DeviceIssuer($this->devices, $this->random);
    }

    protected function authenticator(): DeviceAuthenticator
    {
        return new DeviceAuthenticator($this->devices, $this->users, $this->clock);
    }

    protected function adminLogin(): AdminLogin
    {
        return new AdminLogin($this->users, $this->issuer(), AppHarness::fastHasher(), $this->clock);
    }

    protected function createUser(string $name, Role $role, ?string $password = null): User
    {
        return (new UserAdministration($this->users, AppHarness::fastHasher()))->create($name, $role, $password);
    }
}
