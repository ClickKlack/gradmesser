<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Statistics;

use Gradmesser\Statistics\YearRanking;
use PHPUnit\Framework\TestCase;

final class YearRankingTest extends TestCase
{
    public function testWarmestFirstWithSharedRankAndEarlierYearFirst(): void
    {
        self::assertSame(
            [
                ['rank' => 1, 'year' => 1979, 'mean_tenths' => 22.5],
                ['rank' => 1, 'year' => 2001, 'mean_tenths' => 22.5],
                ['rank' => 3, 'year' => 1990, 'mean_tenths' => 0.0],
                ['rank' => 4, 'year' => 1985, 'mean_tenths' => -3.25],
            ],
            YearRanking::warmestFirst([2001 => 22.5, 1985 => -3.25, 1979 => 22.5, 1990 => 0.0]),
        );
    }

    public function testEmptyAndSingle(): void
    {
        self::assertSame([], YearRanking::warmestFirst([]));
        self::assertSame(
            [['rank' => 1, 'year' => 2000, 'mean_tenths' => -1.0]],
            YearRanking::warmestFirst([2000 => -1.0]),
        );
    }
}
