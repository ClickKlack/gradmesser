<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Repository;

use DateTimeImmutable;
use Gradmesser\Repository\PushSubscriptionRepository;
use Gradmesser\Tests\Support\Sql;
use Gradmesser\Tests\Support\TestDatabase;
use PDO;
use PHPUnit\Framework\TestCase;

final class PushSubscriptionRepositoryTest extends TestCase
{
    private PDO $pdo;
    private PushSubscriptionRepository $repository;
    private DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->pdo = TestDatabase::create();
        $this->repository = new PushSubscriptionRepository($this->pdo);
        $this->now = new DateTimeImmutable('2027-03-14T15:00:00Z');
        $this->pdo->exec("INSERT INTO users (id, display_name, role, created_at, updated_at) VALUES
            (1, 'recorder', 'recorder', '2027-01-01T00:00:00Z', '2027-01-01T00:00:00Z'),
            (2, 'admin', 'admin', '2027-01-01T00:00:00Z', '2027-01-01T00:00:00Z')");
        $this->device(1, 1);
        $this->device(2, 1);
        $this->device(3, 2);
        $this->device(4, 1, revoked: true);
        $this->device(5, 1, expiresAt: '2027-03-14T15:00:00Z');
    }

    private function device(
        int $id,
        int $userId,
        bool $revoked = false,
        string $expiresAt = '2028-01-01T00:00:00Z',
    ): void {
        $this->pdo->prepare(
            'INSERT INTO devices (id, user_id, token_hash, label, created_at, expires_at, revoked_at)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $id, $userId, 'hash-' . $id, 'Gerät ' . $id, '2027-01-01T00:00:00Z', $expiresAt,
            $revoked ? '2027-02-01T00:00:00Z' : null,
        ]);
    }

    private function save(int $deviceId, string $endpoint = ''): void
    {
        $endpoint = $endpoint ?: 'https://push.example.org/' . $deviceId;
        $this->repository->save($deviceId, $endpoint, 'p' . $deviceId, 'a' . $deviceId, $this->now);
    }

    public function testSavesAndFindsSubscription(): void
    {
        $this->save(1);

        $found = $this->repository->findForDevice(1);
        self::assertNotNull($found);
        self::assertSame(1, $found->deviceId);
        self::assertSame('https://push.example.org/1', $found->endpoint);
        self::assertSame('p1', $found->publicKey);
        self::assertSame('a1', $found->authToken);
        self::assertNull($this->repository->findForDevice(2));
    }

    public function testNewSubscriptionReplacesOldOneOfDevice(): void
    {
        $this->save(1, 'https://push.example.org/alt');
        $this->save(1, 'https://push.example.org/neu');

        self::assertSame('https://push.example.org/neu', $this->repository->findForDevice(1)?->endpoint);
        self::assertSame(1, Sql::query($this->pdo, 'SELECT count(*) FROM push_subscriptions')->fetchColumn());
    }

    public function testSameEndpointMovesToNewDevice(): void
    {
        $this->save(1, 'https://push.example.org/browser');
        $this->save(2, 'https://push.example.org/browser');

        self::assertNull($this->repository->findForDevice(1));
        self::assertSame(2, $this->repository->findForDevice(2)?->deviceId);
    }

    public function testRecipientsAreActiveRecorderDevicesOnly(): void
    {
        foreach ([1, 2, 3, 4, 5] as $device) {
            $this->save($device);
        }

        $devices = array_map(static fn ($s) => $s->deviceId, $this->repository->findForRecorders($this->now));

        self::assertSame([1, 2], $devices);
    }

    public function testDeleteAndSuccess(): void
    {
        $this->save(1);
        $this->save(2);
        $found = $this->repository->findForDevice(1);
        self::assertNotNull($found);
        $id = $found->id;

        $this->repository->recordSuccess($id, $this->now);
        self::assertSame(
            '2027-03-14T15:00:00Z',
            Sql::query($this->pdo, 'SELECT last_success_at FROM push_subscriptions WHERE device_id = 1')->fetchColumn(),
        );

        $this->repository->delete($id);
        $this->repository->deleteForDevice(2);
        self::assertNull($this->repository->findForDevice(1));
        self::assertNull($this->repository->findForDevice(2));
    }
}
