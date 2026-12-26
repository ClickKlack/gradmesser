<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Security;

use Gradmesser\Repository\RateLimitRepository;
use Gradmesser\Security\AttemptLimiter;
use Gradmesser\Tests\Support\FixedClock;
use Gradmesser\Tests\Support\Sql;
use Gradmesser\Tests\Support\TestDatabase;
use PDO;
use PHPUnit\Framework\TestCase;

final class AttemptLimiterTest extends TestCase
{
    private PDO $pdo;
    private AttemptLimiter $limiter;

    protected function setUp(): void
    {
        $this->pdo = TestDatabase::create();
        // Die Bibliothek rechnet intern mit der echten Uhr; die Ablage muss dazu passen.
        $clock = new FixedClock(new \DateTimeImmutable());
        $this->limiter = new AttemptLimiter(new RateLimitRepository($this->pdo, $clock));
    }

    public function testFourFailuresStillAllowAnAttempt(): void
    {
        $this->recordFailures(AttemptLimiter::PASSWORD, '192.0.2.1', 4);

        self::assertFalse($this->limiter->isBlocked(AttemptLimiter::PASSWORD, '192.0.2.1'));
    }

    public function testFiveFailuresBlockThisIp(): void
    {
        $this->recordFailures(AttemptLimiter::PASSWORD, '192.0.2.1', 5);

        self::assertTrue($this->limiter->isBlocked(AttemptLimiter::PASSWORD, '192.0.2.1'));
        self::assertFalse($this->limiter->isBlocked(AttemptLimiter::PASSWORD, '192.0.2.2'));
    }

    public function testKindsAreCountedSeparately(): void
    {
        $this->recordFailures(AttemptLimiter::PASSWORD, '192.0.2.1', 5);

        self::assertFalse($this->limiter->isBlocked(AttemptLimiter::PAIRING, '192.0.2.1'));
    }

    public function testCodesHaveAGlobalLimit(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $this->recordFailures(AttemptLimiter::PAIRING, '192.0.2.' . $i, 1);
        }

        self::assertTrue($this->limiter->isBlocked(AttemptLimiter::PAIRING, '198.51.100.1'));
        self::assertFalse($this->limiter->isBlocked(AttemptLimiter::PASSWORD, '198.51.100.1'));
    }

    public function testCheckingDoesNotCount(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->limiter->isBlocked(AttemptLimiter::PAIRING, '192.0.2.1');
        }

        self::assertSame(0, (int) Sql::query($this->pdo, 'SELECT COUNT(*) FROM rate_limits')->fetchColumn());
    }

    public function testIpIsStoredOnlyAsHash(): void
    {
        $this->recordFailures(AttemptLimiter::PASSWORD, '192.0.2.1', 1);

        $ids = implode(' ', Sql::query($this->pdo, 'SELECT id FROM rate_limits')->fetchAll(PDO::FETCH_COLUMN));

        self::assertStringNotContainsString('192.0.2.1', $ids);
        self::assertStringContainsString(hash('sha256', '192.0.2.1'), $ids);
    }

    private function recordFailures(string $kind, string $ip, int $times): void
    {
        for ($i = 0; $i < $times; $i++) {
            $this->limiter->recordFailure($kind, $ip);
        }
    }
}
