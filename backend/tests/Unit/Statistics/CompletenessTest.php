<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Statistics;

use Gradmesser\Statistics\Completeness;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class CompletenessTest extends TestCase
{
    public function testYearCountsFrom58Of72ByDefault(): void
    {
        $completeness = new Completeness();

        self::assertFalse($completeness->isYearReliable(57));
        self::assertTrue($completeness->isYearReliable(58));
        self::assertTrue($completeness->isYearReliable(72));
    }

    public function testYearThresholdIsAdjustable(): void
    {
        $completeness = new Completeness(60);

        self::assertFalse($completeness->isYearReliable(59));
        self::assertTrue($completeness->isYearReliable(60));
    }

    public function testMonthNeedsThreeValues(): void
    {
        $completeness = new Completeness();

        self::assertFalse($completeness->isMonthReliable(2));
        self::assertTrue($completeness->isMonthReliable(3));
    }

    public function testThresholdBelowOneIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Completeness(0);
    }

    public function testThresholdAbove72IsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new Completeness(73);
    }
}
