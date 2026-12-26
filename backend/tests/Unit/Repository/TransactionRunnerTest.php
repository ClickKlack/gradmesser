<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Repository;

use Gradmesser\Repository\TransactionRunner;
use Gradmesser\Tests\Support\Sql;
use Gradmesser\Tests\Support\TestDatabase;
use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class TransactionRunnerTest extends TestCase
{
    private PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = TestDatabase::create();
    }

    public function testCommitsAndReturnsResult(): void
    {
        $result = (new TransactionRunner($this->pdo))->run(function (): string {
            $this->insertSetting();

            return 'fertig';
        });

        self::assertSame('fertig', $result);
        self::assertSame(1, $this->settingCount());
        self::assertFalse($this->pdo->inTransaction());
    }

    public function testRollsBackOnException(): void
    {
        try {
            $this->runFailing();
        } catch (RuntimeException) {
            // Erwartet; geprüft wird der Zustand danach.
        }

        self::assertSame(0, $this->settingCount());
        self::assertFalse($this->pdo->inTransaction());
    }

    public function testExceptionIsPassedOn(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Abbruch');

        $this->runFailing();
    }

    private function runFailing(): void
    {
        (new TransactionRunner($this->pdo))->run(function (): void {
            $this->insertSetting();
            throw new RuntimeException('Abbruch');
        });
    }

    private function insertSetting(): void
    {
        $this->pdo->exec("INSERT INTO settings (key, value, updated_at) VALUES ('k', 'v', '2027-01-01T00:00:00Z')");
    }

    private function settingCount(): int
    {
        return (int) Sql::query($this->pdo, 'SELECT COUNT(*) FROM settings')->fetchColumn();
    }
}
