<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Statistics;

use Gradmesser\Statistics\Season;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SeasonTest extends TestCase
{
    /**
     * @return iterable<string, array{int, int, string, int}>
     */
    public static function months(): iterable
    {
        yield 'Dezember zählt zum Winter des Folgejahres' => [2025, 12, Season::WINTER, 2026];
        yield 'Januar' => [2026, 1, Season::WINTER, 2026];
        yield 'Februar' => [2026, 2, Season::WINTER, 2026];
        yield 'März' => [2026, 3, Season::SPRING, 2026];
        yield 'Mai' => [2026, 5, Season::SPRING, 2026];
        yield 'Juni' => [2026, 6, Season::SUMMER, 2026];
        yield 'August' => [2026, 8, Season::SUMMER, 2026];
        yield 'September' => [2026, 9, Season::AUTUMN, 2026];
        yield 'November' => [2026, 11, Season::AUTUMN, 2026];
    }

    #[DataProvider('months')]
    public function testMeteorologicalSeasons(int $year, int $month, string $season, int $seasonYear): void
    {
        self::assertSame(['season' => $season, 'year' => $seasonYear], Season::of($year, $month));
    }

    public function testFrostWinterRunsFromJulyToJune(): void
    {
        self::assertSame(2025, Season::frostWinterStart(2025, 7));
        self::assertSame(2025, Season::frostWinterStart(2025, 11));
        self::assertSame(2025, Season::frostWinterStart(2026, 3));
        self::assertSame(2025, Season::frostWinterStart(2026, 6));
        self::assertSame(2026, Season::frostWinterStart(2026, 7));
    }

    public function testInvalidMonthIsRejectedForSeasons(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Season::of(2026, 13);
    }

    public function testInvalidMonthIsRejectedForFrostWinter(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Season::frostWinterStart(2026, 0);
    }
}
