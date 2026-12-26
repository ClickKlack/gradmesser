<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Statistics;

use Gradmesser\Statistics\FieldSummary;
use PHPUnit\Framework\TestCase;

final class FieldSummaryTest extends TestCase
{
    public function testSummarizesValuesWithCount(): void
    {
        self::assertSame(
            ['n' => 4, 'mean_tenths' => 2.75, 'median_tenths' => 1.5, 'min_tenths' => -3, 'max_tenths' => 11],
            FieldSummary::of([0, 3, 11, -3])->toArray(),
        );
    }

    public function testEmptySummaryKeepsZeroCount(): void
    {
        self::assertSame(
            ['n' => 0, 'mean_tenths' => null, 'median_tenths' => null, 'min_tenths' => null, 'max_tenths' => null],
            FieldSummary::of([])->toArray(),
        );
    }
}
