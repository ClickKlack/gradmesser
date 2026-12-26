<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Repository;

use Gradmesser\Repository\RateLimitRepository;
use Gradmesser\Tests\Support\FixedClock;
use Gradmesser\Tests\Support\Sql;
use Gradmesser\Tests\Support\TestDatabase;
use PDO;
use PHPUnit\Framework\TestCase;
use Symfony\Component\RateLimiter\Policy\Window;

final class RateLimitRepositoryTest extends TestCase
{
    private PDO $pdo;
    private FixedClock $clock;
    private RateLimitRepository $repository;

    protected function setUp(): void
    {
        $this->pdo = TestDatabase::create();
        $this->clock = FixedClock::at('2027-03-14T15:00:00Z');
        $this->repository = new RateLimitRepository($this->pdo, $this->clock);
    }

    public function testSavedStateIsReadBack(): void
    {
        $window = new Window('password-abc', 900, 5);
        $window->add(2, 0.0);

        $this->repository->save($window);
        $loaded = $this->repository->fetch('password-abc');

        self::assertInstanceOf(Window::class, $loaded);
        self::assertSame(3, $loaded->getAvailableTokens(1.0));
    }

    public function testSavingAgainReplacesState(): void
    {
        $this->repository->save(new Window('a', 900, 5));
        $this->repository->save(new Window('a', 900, 5));

        self::assertSame(1, (int) Sql::query($this->pdo, 'SELECT COUNT(*) FROM rate_limits')->fetchColumn());
    }

    public function testExpiredStateIsGone(): void
    {
        $this->repository->save(new Window('a', 900, 5));
        $this->clock->advance('+899 seconds');
        self::assertNotNull($this->repository->fetch('a'));

        $this->clock->advance('+1 second');

        self::assertNull($this->repository->fetch('a'));
        self::assertSame(0, (int) Sql::query($this->pdo, 'SELECT COUNT(*) FROM rate_limits')->fetchColumn());
    }

    public function testUnknownIdGivesNothing(): void
    {
        self::assertNull($this->repository->fetch('unbekannt'));
    }

    public function testDeleteRemovesState(): void
    {
        $this->repository->save(new Window('a', 900, 5));

        $this->repository->delete('a');

        self::assertNull($this->repository->fetch('a'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function foreignStates(): iterable
    {
        yield 'kein Base64' => ['%%%'];
        yield 'fremde Klasse' => [base64_encode(serialize(new \ArrayObject()))];
        yield 'kaputt' => [base64_encode('kein serialisiertes Objekt')];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('foreignStates')]
    public function testForeignContentIsIgnored(string $state): void
    {
        $this->pdo->prepare('INSERT INTO rate_limits (id, state, expires_at) VALUES (?, ?, ?)')
            ->execute(['a', $state, 9_999_999_999]);

        self::assertNull($this->repository->fetch('a'));
    }
}
