<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Statistics;

use Gradmesser\Statistics\TheilSen;
use PHPUnit\Framework\TestCase;

final class TheilSenTest extends TestCase
{
    public function testStraightLineKeepsItsSlope(): void
    {
        $points = [2000 => 1.0, 2001 => 3.0, 2002 => 5.0];

        self::assertSame(2.0, TheilSen::slope($points));
        self::assertSame(-3999.0, TheilSen::intercept($points, 2.0));
    }

    public function testOutlierBarelyMovesTheSlope(): void
    {
        // Sechs der zehn paarweisen Steigungen sind 1, der Ausreißer erzeugt nur die übrigen vier.
        $points = [1 => 1.0, 2 => 2.0, 3 => 50.0, 4 => 4.0, 5 => 5.0];

        self::assertSame(1.0, TheilSen::slope($points));
        self::assertSame(0.0, TheilSen::intercept($points, 1.0));
    }

    public function testEvenNumberOfSlopesTakesMeanOfMiddleTwo(): void
    {
        // Drei Punkte mit Lücke, drei Steigungen 2, 8/3 und 3: der mittlere zählt.
        self::assertEqualsWithDelta(8 / 3, TheilSen::slope([0 => 0.0, 1 => 2.0, 3 => 8.0]), 1e-12);
        // Vier Punkte, sechs Steigungen 1, 1, 2, 2,5, 2,5, 4: Mittel aus 2 und 2,5.
        self::assertSame(2.25, TheilSen::slope([0 => 0.0, 1 => 1.0, 2 => 5.0, 3 => 6.0]));
    }

    public function testNegativeSlopeAndUnsortedKeys(): void
    {
        self::assertSame(-0.5, TheilSen::slope([2010 => -1.0, 2000 => 4.0, 2004 => 2.0]));
    }

    public function testFewerThanTwoPointsHaveNoSlope(): void
    {
        self::assertNull(TheilSen::slope([]));
        self::assertNull(TheilSen::slope([2000 => 1.5]));
        self::assertNull(TheilSen::intercept([], 1.0));
    }
}
