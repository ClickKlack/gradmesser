<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Repository;

use DateTimeImmutable;
use Gradmesser\Repository\MaintenancePlanRepository;
use Gradmesser\Tests\Support\TestDatabase;
use PDOException;
use PHPUnit\Framework\TestCase;

final class MaintenancePlanRepositoryTest extends TestCase
{
    private MaintenancePlanRepository $plans;

    protected function setUp(): void
    {
        $this->plans = new MaintenancePlanRepository(TestDatabase::create());
    }

    private function store(string $hash = 'abcdef0123456789', string $reason = 'Tippfehler'): void
    {
        $this->plans->store(
            $hash,
            [['kind' => 'setting', 'target' => 'target_time', 'before' => null, 'after' => '18:00 Uhr – ü']],
            $reason,
            new DateTimeImmutable('2026-12-28T10:00:00Z'),
            new DateTimeImmutable('2026-12-28T11:00:00Z'),
        );
    }

    public function testStoresAndFindsAPlan(): void
    {
        $this->store();

        self::assertSame(
            [
                'hash' => 'abcdef0123456789',
                'changes' => [['kind' => 'setting', 'target' => 'target_time', 'before' => null,
                    'after' => '18:00 Uhr – ü']],
                'reason' => 'Tippfehler',
                'expires_at' => '2026-12-28T11:00:00Z',
                'applied_at' => null,
            ],
            $this->plans->find('abcdef0123456789'),
        );
        self::assertNull($this->plans->find('0000000000000000'));
    }

    public function testMarksAppliedOnlyOnce(): void
    {
        $this->store();
        $at = new DateTimeImmutable('2026-12-28T10:30:00Z');

        self::assertTrue($this->plans->markApplied('abcdef0123456789', $at));
        self::assertFalse($this->plans->markApplied('abcdef0123456789', $at));
        self::assertFalse($this->plans->markApplied('0000000000000000', $at));
        self::assertSame('2026-12-28T10:30:00Z', $this->plans->find('abcdef0123456789')['applied_at'] ?? null);
    }

    public function testRejectsDuplicateHashAndEmptyReason(): void
    {
        $this->store();
        try {
            $this->store();
            self::fail('Ausnahme erwartet');
        } catch (PDOException) {
        }

        $this->expectException(PDOException::class);

        $this->store('1111111111111111', ' ');
    }
}
