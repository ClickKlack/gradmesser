<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Repository;

use DateTimeImmutable;
use Gradmesser\Repository\ReminderRepository;
use Gradmesser\Tests\Support\Sql;
use Gradmesser\Tests\Support\TestDatabase;
use PDO;
use PHPUnit\Framework\TestCase;

final class ReminderRepositoryTest extends TestCase
{
    private PDO $pdo;
    private ReminderRepository $repository;

    protected function setUp(): void
    {
        $this->pdo = TestDatabase::create();
        $this->repository = new ReminderRepository($this->pdo);
        $this->pdo->exec("INSERT INTO users (id, display_name, role, created_at, updated_at)
            VALUES (1, 'recorder', 'recorder', '2027-01-01T00:00:00Z', '2027-01-01T00:00:00Z')");
        $this->pdo->exec("INSERT INTO devices (id, user_id, token_hash, label, created_at, expires_at) VALUES
            (1, 1, 'h1', 'Gerät 1', '2027-01-01T00:00:00Z', '2028-01-01T00:00:00Z'),
            (2, 1, 'h2', 'Gerät 2', '2027-01-01T00:00:00Z', '2028-01-01T00:00:00Z')");
    }

    public function testUnknownReminderHasNoStatus(): void
    {
        self::assertNull($this->repository->status('2027-01-15', 'before', 1));
    }

    public function testFailedReminderCanLaterBeSent(): void
    {
        $first = new DateTimeImmutable('2027-01-15T15:45:00Z');
        $this->repository->record('2027-01-15', 'before', 1, ReminderRepository::FAILED, $first);
        self::assertSame('failed', $this->repository->status('2027-01-15', 'before', 1));

        $retry = new DateTimeImmutable('2027-01-15T15:50:00Z');
        $this->repository->record('2027-01-15', 'before', 1, ReminderRepository::SENT, $retry);

        self::assertSame('sent', $this->repository->status('2027-01-15', 'before', 1));
        self::assertSame(
            [['created_at' => '2027-01-15T15:45:00Z', 'updated_at' => '2027-01-15T15:50:00Z']],
            Sql::query($this->pdo, 'SELECT created_at, updated_at FROM reminders')->fetchAll(PDO::FETCH_ASSOC),
        );
    }

    public function testStatusIsKeptPerDateKindAndDevice(): void
    {
        $now = new DateTimeImmutable('2027-01-15T15:45:00Z');
        $this->repository->record('2027-01-15', 'before', 1, ReminderRepository::SENT, $now);

        self::assertNull($this->repository->status('2027-01-15', 'after', 1));
        self::assertNull($this->repository->status('2027-01-15', 'before', 2));
        self::assertNull($this->repository->status('2027-01-20', 'before', 1));
    }
}
