<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Statistics;

use Gradmesser\Statistics\Descriptive;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DescriptiveTest extends TestCase
{
    public function testMeanOfPresentValues(): void
    {
        self::assertEqualsWithDelta(23.3333, Descriptive::mean([10, 20, 40]), 0.0001);
        self::assertSame(-15.0, Descriptive::mean([-10, -20]));
    }

    public function testMeanOfOppositeValuesIsZeroNotNull(): void
    {
        self::assertSame(0.0, Descriptive::mean([-5, 5]));
        self::assertSame(0.0, Descriptive::median([0]));
    }

    public function testEmptySeriesHasNoFigures(): void
    {
        self::assertNull(Descriptive::mean([]));
        self::assertNull(Descriptive::median([]));
        self::assertNull(Descriptive::quantile([], 0.9));
        self::assertNull(Descriptive::standardDeviation([]));
        self::assertNull(Descriptive::min([]));
        self::assertNull(Descriptive::max([]));
    }

    public function testMedianOfOddAndEvenCountIgnoresOrder(): void
    {
        self::assertSame(2.0, Descriptive::median([3, 1, 2]));
        self::assertSame(2.5, Descriptive::median([4, 1, 3, 2]));
        self::assertSame(7.0, Descriptive::median([7]));
        self::assertSame(-15.0, Descriptive::median([-30, 0, -10, -20]));
    }

    /**
     * Von Hand nach Typ 7: Position p · (n − 1), dazwischen linear.
     *
     * @return iterable<string, array{list<int>, float, float}>
     */
    public static function quantiles(): iterable
    {
        yield 'P25 zwischen erstem und zweitem' => [[4, 1, 3, 2], 0.25, 1.75];
        yield 'P90 zwischen viertem und fünftem' => [[10, 20, 30, 40, 50], 0.9, 46.0];
        yield 'P10 negativ' => [[-50, -40, -30, -20, -10], 0.1, -46.0];
        yield 'P0 ist das Minimum' => [[5, 9, 7], 0.0, 5.0];
        yield 'P100 ist das Maximum' => [[5, 9, 7], 1.0, 9.0];
        yield 'ein Wert' => [[12], 0.75, 12.0];
    }

    /**
     * @param list<int> $values
     */
    #[DataProvider('quantiles')]
    public function testQuantileInterpolatesLikeExcel(array $values, float $probability, float $expected): void
    {
        self::assertEqualsWithDelta($expected, Descriptive::quantile($values, $probability), 1e-9);
    }

    public function testQuantileOutsideRangeIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Descriptive::quantile([1, 2], 1.1);
    }

    public function testQuantileBelowZeroIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Descriptive::quantile([1, 2], -0.1);
    }

    public function testStandardDeviationUsesSampleDivisor(): void
    {
        // Mittel 5, Summe der Quadrate 32, geteilt durch 7.
        self::assertEqualsWithDelta(sqrt(32 / 7), Descriptive::standardDeviation([2, 4, 4, 4, 5, 5, 7, 9]), 1e-9);
        self::assertSame(0.0, Descriptive::standardDeviation([3, 3]));
        self::assertNull(Descriptive::standardDeviation([3]));
    }

    public function testMinAndMax(): void
    {
        self::assertSame(-12, Descriptive::min([5, -12, 0]));
        self::assertSame(5, Descriptive::max([5, -12, 0]));
    }

    public function testRankCountsOnlyStrictlyWarmerOrColder(): void
    {
        $values = [59, 60, 59, 30, -5];

        self::assertSame(2, Descriptive::warmRank(59, $values));
        self::assertSame(1, Descriptive::warmRank(60, $values));
        self::assertSame(5, Descriptive::warmRank(-5, $values));
        self::assertSame(1, Descriptive::coldRank(-5, $values));
        self::assertSame(3, Descriptive::coldRank(59, $values));
        self::assertSame(1, Descriptive::warmRank(0, []));
    }
}
