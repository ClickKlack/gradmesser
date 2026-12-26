<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Statistics;

use Gradmesser\Capture\ReadingValues;
use Gradmesser\Statistics\Completeness;
use Gradmesser\Statistics\FrostAndHeat;
use Gradmesser\Statistics\ReadingSeries;
use PHPUnit\Framework\TestCase;

/**
 * Erfundene Winter 2024/25 und 2025/26. Heute ist der 14.03.2026, Jahre ab drei Werten belastbar.
 */
final class FrostAndHeatTest extends TestCase
{
    /**
     * @return array<string, mixed>
     */
    private static function build(): array
    {
        $r = RecordsTest::reading(...);

        return FrostAndHeat::build(new ReadingSeries([
            $r('2024-11-25', 5, null, -10, 50),
            $r('2024-11-30', 6, null, -20, -5),
            $r('2024-12-05', 1, null, 10, 60),
            $r('2025-01-05', 1, null, -30, -10),
            $r('2025-01-10', 2, null, -5, null),
            $r('2025-01-15', 3, null, null, 20),
            $r('2025-03-31', 6, null, -1, 120),
            $r('2025-07-20', 4, null, 150, 300),
            $r('2025-07-25', 5, null, 160, 310),
            $r('2025-07-31', 6, null, 140, 260),
            $r('2026-02-05', 1, null, -15, 30),
        ]), new Completeness(3), '2026-03-14');
    }

    public function testCountsPerYearNewestFirst(): void
    {
        $years = self::build()['years'];

        self::assertSame(
            ['year' => 2026, 'readings' => 1, 'frost' => 1, 'ice' => 0, 'warm' => 0, 'hot' => 0,
                'reliable' => false, 'running' => true],
            $years[0],
        );
        self::assertSame(
            ['year' => 2025, 'readings' => 7, 'frost' => 3, 'ice' => 1, 'warm' => 3, 'hot' => 2,
                'reliable' => true, 'running' => false],
            $years[1],
        );
        self::assertSame([2, 1, true], [$years[2]['frost'], $years[2]['ice'], $years[2]['reliable']]);
    }

    public function testWinterRunsFromJulyToJune(): void
    {
        $winters = self::build()['winters'];

        self::assertSame([
            'start_year' => 2025, 'readings' => 4, 'frost' => 1,
            'first_frost' => '2026-02-05', 'last_frost' => '2026-02-05', 'running' => true,
        ], $winters[0]);
        self::assertSame([
            'start_year' => 2024, 'readings' => 7, 'frost' => 5,
            'first_frost' => '2024-11-25', 'last_frost' => '2025-03-31', 'running' => false,
        ], $winters[1]);
        self::assertCount(2, $winters);
    }

    public function testWinterWithoutFrostHasNoDates(): void
    {
        $r = RecordsTest::reading(...);
        $winters = FrostAndHeat::build(
            new ReadingSeries([$r('2020-08-05', 1, null, 120, 250)]),
            new Completeness(3),
            '2026-03-14',
        )['winters'];

        self::assertSame(
            [null, null, 0],
            [$winters[0]['first_frost'], $winters[0]['last_frost'], $winters[0]['frost']],
        );
    }

    public function testRunsEndAtGapsAndMissingValues(): void
    {
        $runs = self::build()['runs'];
        $brief = static fn (array $list): array => array_map(
            static fn (array $run): array => [$run['rank'], $run['start'], $run['end'], $run['length']],
            $list,
        );

        self::assertSame([
            [1, '2025-01-05', '2025-01-10', 2],
            [1, '2024-11-25', '2024-11-30', 2],
            [3, '2026-02-05', '2026-02-05', 1],
            [3, '2025-03-31', '2025-03-31', 1],
        ], $brief($runs['frost']));
        // Am 10.01. fehlt der HT: die Dauerfrostfolge endet am 05.01.
        self::assertSame(
            [[1, '2025-01-05', '2025-01-05', 1], [1, '2024-11-30', '2024-11-30', 1]],
            $brief($runs['ice']),
        );
        self::assertSame([[1, '2025-07-20', '2025-07-31', 3]], $brief($runs['warm']));
        self::assertSame([[1, '2025-07-20', '2025-07-25', 2]], $brief($runs['hot']));
    }

    public function testKeepsOnlyTheLongestRuns(): void
    {
        $r = RecordsTest::reading(...);
        $readings = [];
        for ($month = 1; $month <= 7; $month++) {
            $readings[] = $r(sprintf('2010-%02d-05', $month), 1, null, -10, 10);
        }

        $frost = FrostAndHeat::build(new ReadingSeries($readings), new Completeness(3), '2026-03-14')['runs']['frost'];

        self::assertCount(FrostAndHeat::TOP_RUNS, $frost);
        self::assertSame([1, 1, 1, 1, 1], array_column($frost, 'rank'));
        self::assertSame('2010-07-05', $frost[0]['start']);
    }

    public function testThresholdsAtTheirLimits(): void
    {
        self::assertFalse(FrostAndHeat::counts('frost', new ReadingValues(null, 0, null)));
        self::assertTrue(FrostAndHeat::counts('frost', new ReadingValues(null, -1, null)));
        self::assertFalse(FrostAndHeat::counts('ice', new ReadingValues(null, null, 0)));
        self::assertTrue(FrostAndHeat::counts('warm', new ReadingValues(null, null, 250)));
        self::assertFalse(FrostAndHeat::counts('warm', new ReadingValues(null, null, 249)));
        self::assertTrue(FrostAndHeat::counts('hot', new ReadingValues(null, null, 300)));
        self::assertFalse(FrostAndHeat::counts('hot', new ReadingValues(null, null, 299)));
    }

    public function testUnknownKindIsAnError(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        FrostAndHeat::counts('nebel', new ReadingValues(null, null, null));
    }

    public function testWinterOfDate(): void
    {
        self::assertSame(2024, FrostAndHeat::winterOf('2025-06-30'));
        self::assertSame(2025, FrostAndHeat::winterOf('2025-07-01'));
        self::assertSame(2025, FrostAndHeat::winterOf('2026-01-05'));
    }
}
