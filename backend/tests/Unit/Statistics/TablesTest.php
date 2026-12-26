<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Statistics;

use Gradmesser\Capture\ReadingValues;
use Gradmesser\Statistics\Completeness;
use Gradmesser\Statistics\ReadingSeries;
use Gradmesser\Statistics\ReferencePeriod;
use Gradmesser\Statistics\SlotReading;
use Gradmesser\Statistics\Tables;
use PHPUnit\Framework\TestCase;

/**
 * Erfundene Juli-Werte 2000 bis 2002, Referenz 2000 bis 2001, Jahre ab drei Werten belastbar.
 */
final class TablesTest extends TestCase
{
    private static function series(): ReadingSeries
    {
        $reading = static fn (string $date, int $slot, ?int $current, ?int $min, ?int $max): SlotReading =>
            new SlotReading(
                $date,
                (int) substr($date, 0, 4),
                (int) substr($date, 5, 2),
                $slot,
                new ReadingValues($current, $min, $max),
            );

        return new ReadingSeries([
            $reading('2000-07-05', 1, 200, 0, 280),
            $reading('2000-07-10', 2, 220, 120, 290),
            $reading('2000-07-15', 3, 240, 140, 300),
            $reading('2001-07-05', 1, 260, 160, 360),
            $reading('2001-07-10', 2, null, 150, 280),
            $reading('2001-07-15', 3, 240, 140, 299),
            $reading('2002-01-05', 1, -50, -150, 50),
            $reading('2002-07-05', 1, 180, 80, 250),
            $reading('2002-07-10', 2, 200, 100, 260),
            $reading('2002-07-15', 3, 220, 120, 270),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function months(string $statistic = 'mean'): array
    {
        return Tables::months(
            self::series(),
            'current',
            $statistic,
            2000,
            2002,
            new ReferencePeriod(2000, 2001),
            new Completeness(3),
        );
    }

    public function testMonthCellsWithAnomalyAndHighlights(): void
    {
        $july = self::months()['rows'][6];

        self::assertSame(7, $july['month']);
        self::assertSame(
            ['year' => 2000, 'value' => 220.0, 'n' => 3, 'reliable' => true, 'anomaly' => -12.0,
                'warmest' => true, 'coldest' => false],
            $july['cells'][0],
        );
        // Zwei Werte reichen nicht für einen belastbaren Monat und zählen nicht als wärmster.
        self::assertSame(250.0, $july['cells'][1]['value']);
        self::assertFalse($july['cells'][1]['reliable']);
        self::assertFalse($july['cells'][1]['warmest']);
        self::assertTrue($july['cells'][2]['coldest']);
        self::assertSame(['value' => 220.0, 'n' => 8], $july['total']);
        self::assertSame(['value' => 232.0, 'n' => 5], $july['usual']);
    }

    public function testMonthWithoutComparisonStaysPlain(): void
    {
        $january = self::months()['rows'][0];

        self::assertNull($january['cells'][0]['value']);
        self::assertSame(0, $january['cells'][0]['n']);
        self::assertSame(-50.0, $january['cells'][2]['value']);
        self::assertNull($january['cells'][2]['anomaly']);
        self::assertFalse($january['cells'][2]['warmest']);
        self::assertSame(['value' => null, 'n' => 0], $january['usual']);
    }

    public function testYearRowUsesAllSingleValuesNotMonthValues(): void
    {
        $year = self::months()['year_row'];

        self::assertSame(137.5, $year['cells'][2]['value']);
        self::assertTrue($year['cells'][2]['coldest']);
        self::assertFalse($year['cells'][1]['reliable']);
        self::assertTrue($year['cells'][0]['warmest']);
        self::assertSame(['value' => 190.0, 'n' => 9], $year['total']);
        self::assertSame(['value' => 232.0, 'n' => 5], $year['usual']);
    }

    public function testOtherStatistics(): void
    {
        self::assertSame(240.0, self::months('max')['rows'][6]['cells'][0]['value']);
        self::assertSame(180.0, self::months('min')['rows'][6]['cells'][2]['value']);
        self::assertSame(220.0, self::months('median')['rows'][6]['cells'][0]['value']);
        self::assertSame(260.0, self::months('max')['rows'][6]['total']['value']);
    }

    public function testUnknownStatisticIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        Tables::statistic('mode', [1]);
    }

    public function testDaysShowSingleValuesWithMeans(): void
    {
        $rows = Tables::days(self::series(), 'current', 2000, 2002, new ReferencePeriod(2000, 2001))['rows'];
        $first = $rows[36];

        self::assertCount(72, $rows);
        self::assertSame(['month' => 7, 'slot' => 1], array_slice($first, 0, 2));
        self::assertSame([200.0, 260.0, 180.0], array_column($first['cells'], 'value'));
        self::assertSame(-30.0, $first['cells'][0]['anomaly']);
        self::assertTrue($first['cells'][1]['warmest']);
        self::assertTrue($first['cells'][2]['coldest']);
        self::assertEqualsWithDelta(640 / 3, $first['total']['value'], 1e-9);
        self::assertSame(['value' => 230.0, 'n' => 2], $first['usual']);
        // Gleichstand: beide Jahre sind die wärmsten.
        self::assertSame([true, true, false], array_column($rows[38]['cells'], 'warmest'));
        self::assertNull($rows[37]['cells'][1]['value']);
        self::assertFalse($rows[37]['cells'][1]['warmest']);
        self::assertSame(['value' => null, 'n' => 0], $rows[0]['usual']);
    }

    public function testYearsNewestFirstWithFrostAndHeat(): void
    {
        $rows = Tables::years(self::series(), 2000, 2002, new Completeness(3));

        self::assertSame([2002, 2001, 2000], array_column($rows, 'year'));
        self::assertSame([4, 3, 3], array_column($rows, 'readings'));
        // NT von genau 0 °C ist kein Frost, HT von genau 30 °C zählt als Hitze.
        self::assertSame([1, 0, 0], array_column($rows, 'frost'));
        self::assertSame([0, 1, 1], array_column($rows, 'hot'));
        self::assertSame(137.5, $rows[0]['current']['mean_tenths']);
        self::assertSame(2, $rows[1]['current']['n']);
        self::assertFalse($rows[1]['current']['reliable']);
        self::assertTrue($rows[1]['min']['reliable']);
        self::assertSame(360, $rows[1]['max']['max_tenths']);
    }
}
