<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Plausibility;

use Gradmesser\Capture\ReadingValues;
use Gradmesser\Plausibility\KnownRange;
use Gradmesser\Plausibility\PlausibilityCheck;
use Gradmesser\Plausibility\Warning;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PlausibilityCheckTest extends TestCase
{
    /**
     * @return list<array{code: string, field: ?string, limit_tenths: ?int}>
     */
    private static function warnings(ReadingValues $values, ?KnownRange $range = null): array
    {
        return array_map(
            static fn (Warning $warning): array => $warning->toArray(),
            PlausibilityCheck::check($values, $range ?? KnownRange::from([])),
        );
    }

    /**
     * @return iterable<string, array{?int, ?int, ?int, bool}>
     */
    public static function storableCases(): iterable
    {
        yield 'untere Grenze' => [-400, null, null, true];
        yield 'obere Grenze' => [null, null, 600, true];
        yield 'null ist ein Wert' => [0, 0, 0, true];
        yield 'zu kalt' => [-401, null, null, false];
        yield 'zu warm' => [null, 601, null, false];
        yield 'zu warm beim HT' => [100, 50, 999, false];
    }

    #[DataProvider('storableCases')]
    public function testOnlyMinusFortyToPlusSixtyIsStorable(?int $current, ?int $min, ?int $max, bool $ok): void
    {
        self::assertSame($ok, PlausibilityCheck::isStorable(new ReadingValues($current, $min, $max)));
    }

    public function testExampleFromSpecCurrentAboveMax(): void
    {
        // „Jetzt sind es 9,6 Grad, der höchste Wert ist aber nur 4,9 Grad.“
        self::assertSame(
            [['code' => 'current_above_max', 'field' => null, 'limit_tenths' => null]],
            self::warnings(new ReadingValues(96, 10, 49)),
        );
    }

    public function testCurrentBelowMinAndSwappedMinMax(): void
    {
        self::assertSame(
            ['current_below_min'],
            array_column(self::warnings(new ReadingValues(-20, -10, 30)), 'code'),
        );
        self::assertSame(
            ['current_above_max', 'current_below_min', 'min_above_max'],
            array_column(self::warnings(new ReadingValues(40, 80, 10)), 'code'),
        );
    }

    public function testEqualValuesAndGapsRaiseNothing(): void
    {
        self::assertSame([], self::warnings(new ReadingValues(30, 30, 30)));
        self::assertSame([], self::warnings(new ReadingValues(96, null, null)));
        self::assertSame([], self::warnings(new ReadingValues(null, 80, null)));
        self::assertSame([], self::warnings(new ReadingValues(-5, -5, null)));
    }

    public function testValuesMoreThanFiveDegreesOutsideTheKnownRange(): void
    {
        $range = KnownRange::from([
            new ReadingValues(20, -30, 80),
            new ReadingValues(40, null, 120),
            new ReadingValues(null, -10, null),
        ]);

        self::assertSame(
            [
                ['code' => 'above_known_range', 'field' => 'current', 'limit_tenths' => 40],
                ['code' => 'below_known_range', 'field' => 'min', 'limit_tenths' => -30],
            ],
            self::warnings(new ReadingValues(91, -81, 120), $range),
        );
    }

    public function testExactlyFiveDegreesOutsideIsStillFine(): void
    {
        $range = KnownRange::from([new ReadingValues(20, -30, 80), new ReadingValues(40, -10, 120)]);

        self::assertSame([], self::warnings(new ReadingValues(90, -80, 170), $range));
        self::assertSame([], self::warnings(new ReadingValues(-30, -80, 30), $range));
    }

    public function testMissingHistoryForAFieldIsIgnored(): void
    {
        $range = KnownRange::from([new ReadingValues(20, null, null)]);

        self::assertNull($range->of('min'));
        self::assertSame([20, 20], $range->of('current'));
        self::assertSame([], self::warnings(new ReadingValues(null, -300, 500), $range));
    }
}
