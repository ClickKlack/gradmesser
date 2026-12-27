<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Repository;

use DateTimeImmutable;
use Gradmesser\Repository\ScheduledTaskRepository;
use Gradmesser\Tests\Support\TestDatabase;
use PDO;
use PHPUnit\Framework\TestCase;

final class ScheduledTaskRepositoryTest extends TestCase
{
    private PDO $pdo;
    private ScheduledTaskRepository $repository;

    protected function setUp(): void
    {
        $this->pdo = TestDatabase::create();
        $this->repository = new ScheduledTaskRepository($this->pdo);
    }

    private static function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable($time);
    }

    public function testUnknownTaskHasNeverRun(): void
    {
        $state = $this->repository->find('backup');

        self::assertSame('backup', $state->name);
        self::assertNull($state->lastStartedAt);
        self::assertNull($state->lastSuccessAt);
        self::assertNull($state->lastFailureAt);
        self::assertSame(0, $state->failuresToday);
        self::assertSame([], $this->repository->all());
    }

    public function testStartAndSuccessAreStored(): void
    {
        $this->repository->recordStart('backup', self::at('2027-01-10T02:00:00Z'));
        $this->repository->recordSuccess('backup', self::at('2027-01-10T02:01:00Z'));

        $state = $this->repository->find('backup');
        self::assertEquals(self::at('2027-01-10T02:00:00Z'), $state->lastStartedAt);
        self::assertEquals(self::at('2027-01-10T02:01:00Z'), $state->lastSuccessAt);
    }

    public function testFailuresAreCountedPerBerlinDayAndSuccessClearsError(): void
    {
        $this->repository->recordStart('backup', self::at('2027-01-10T02:00:00Z'));
        $this->repository->recordFailure('backup', self::at('2027-01-10T02:00:00Z'), 'Platte voll');
        $this->repository->recordFailure('backup', self::at('2027-01-10T03:00:00Z'), 'Platte voll');
        self::assertSame(2, $this->repository->find('backup')->failuresToday);
        self::assertSame('Platte voll', $this->repository->find('backup')->lastError);

        // 23:30 UTC ist in Berlin schon der nächste Tag: Die Zählung beginnt neu.
        $this->repository->recordFailure('backup', self::at('2027-01-10T23:30:00Z'), 'wieder');
        self::assertSame(1, $this->repository->find('backup')->failuresToday);

        $this->repository->recordSuccess('backup', self::at('2027-01-11T01:00:00Z'));
        self::assertNull($this->repository->find('backup')->lastError);
    }

    public function testLongErrorsAreShortened(): void
    {
        $this->repository->recordStart('backup', self::at('2027-01-10T02:00:00Z'));
        $this->repository->recordFailure('backup', self::at('2027-01-10T02:00:00Z'), str_repeat('ä', 600));

        self::assertSame(500, mb_strlen((string) $this->repository->find('backup')->lastError));
    }

    public function testAllListsTasksByName(): void
    {
        $this->repository->recordStart('cron', self::at('2027-01-10T02:00:00Z'));
        $this->repository->recordStart('backup', self::at('2027-01-10T02:00:00Z'));

        self::assertSame(['backup', 'cron'], array_map(static fn ($s) => $s->name, $this->repository->all()));
    }

    public function testLockIsExclusiveUntilReleasedOrExpired(): void
    {
        $now = self::at('2027-01-10T02:00:00Z');
        self::assertTrue($this->repository->acquireLock($now, self::at('2027-01-10T02:10:00Z')));
        self::assertFalse($this->repository->acquireLock(self::at('2027-01-10T02:09:59Z'), $now));
        // Ein abgestürzter Lauf hinterlässt die Sperre; nach Ablauf ist sie frei.
        self::assertTrue(
            $this->repository->acquireLock(self::at('2027-01-10T02:10:00Z'), self::at('2027-01-10T02:20:00Z')),
        );

        $this->repository->releaseLock();
        self::assertTrue(
            $this->repository->acquireLock(self::at('2027-01-10T02:11:00Z'), self::at('2027-01-10T02:21:00Z')),
        );
        self::assertFalse($this->pdo->inTransaction());
    }

    public function testLockRollsBackOnDatabaseError(): void
    {
        $this->pdo->exec('DROP TABLE cron_lock');

        try {
            $this->repository->acquireLock(self::at('2027-01-10T02:00:00Z'), self::at('2027-01-10T02:10:00Z'));
            self::fail('Fehler erwartet');
        } catch (\PDOException) {
            self::assertFalse($this->pdo->inTransaction());
        }
    }
}
