<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Statistics;

use Gradmesser\Capture\ReadingValues;
use Gradmesser\Statistics\Ranking;
use Gradmesser\Statistics\ReadingSeries;
use Gradmesser\Statistics\Records;
use Gradmesser\Statistics\SlotIndex;
use Gradmesser\Statistics\SlotReading;
use PHPUnit\Framework\TestCase;

/**
 * Erfundene Reihe über den Jahreswechsel 2000/2001 mit einer Lücke am 10.01.2001.
 */
final class RecordsTest extends TestCase
{
    public static function reading(string $date, int $slot, ?int $current, ?int $min, ?int $max): SlotReading
    {
        return new SlotReading(
            $date,
            (int) substr($date, 0, 4),
            (int) substr($date, 5, 2),
            $slot,
            new ReadingValues($current, $min, $max),
        );
    }

    private static function series(): ReadingSeries
    {
        return new ReadingSeries([
            self::reading('2000-12-25', 5, 30, -40, 60),
            self::reading('2000-12-31', 6, -20, -60, 10),
            self::reading('2001-01-05', 1, 50, -10, 80),
            self::reading('2001-01-15', 3, 50, null, 90),
            self::reading('2001-01-20', 4, -10, -30, null),
            self::reading('2001-07-05', 1, 250, 120, 345),
        ]);
    }

    /**
     * @param list<array<string, mixed>> $entries
     * @return list<array{mixed, mixed, mixed}>
     */
    private static function brief(array $entries): array
    {
        return array_map(
            static fn (array $entry): array => [$entry['rank'], $entry['reading_date'], $entry['value_tenths']],
            $entries,
        );
    }

    public function testWarmAndColdPerFieldShareRanksOnTies(): void
    {
        $records = Records::build(self::series(), null);
        $current = $records['fields']['current'];

        self::assertNull($records['month']);
        self::assertSame(6, $current['n']);
        self::assertSame([
            [1, '2001-07-05', 250],
            [2, '2001-01-05', 50],
            [2, '2001-01-15', 50],
            [4, '2000-12-25', 30],
            [5, '2001-01-20', -10],
            [6, '2000-12-31', -20],
        ], self::brief($current['warm']));
        self::assertSame([1, '2000-12-31', -20], self::brief($current['cold'])[0]);
        self::assertSame([4, '2001-01-05', 50], self::brief($current['cold'])[3]);
        // Fehlende Werte zählen nicht mit, 0 und negative Werte schon.
        self::assertSame(5, $records['fields']['min']['n']);
        self::assertSame([1, '2000-12-31', -60], self::brief($records['fields']['min']['cold'])[0]);
        self::assertSame([1, '2001-07-05', 345], self::brief($records['fields']['max']['warm'])[0]);
    }

    public function testLargestRangeNeedsBothValues(): void
    {
        $range = Records::build(self::series(), null)['range'];

        self::assertSame(4, $range['n']);
        self::assertSame(
            [[1, '2001-07-05', 225], [2, '2000-12-25', 100], [3, '2001-01-05', 90], [4, '2000-12-31', 70]],
            self::brief($range['largest']),
        );
        self::assertSame(120, $range['largest'][0]['min_tenths']);
        self::assertSame(345, $range['largest'][0]['max_tenths']);
    }

    public function testJumpsOnlyBetweenNeighbouringReadingDates(): void
    {
        $jumps = Records::build(self::series(), null)['jumps'];

        // Über den Jahreswechsel zählt der Sprung, über die Lücke am 10.01. nicht.
        self::assertSame(3, $jumps['n']);
        self::assertSame([[1, '2001-01-05', 70]], self::brief($jumps['rises']));
        self::assertSame('2000-12-31', $jumps['rises'][0]['from_date']);
        self::assertSame(-20, $jumps['rises'][0]['from_tenths']);
        self::assertSame(50, $jumps['rises'][0]['to_tenths']);
        self::assertSame([[1, '2001-01-20', -60], [2, '2000-12-31', -50]], self::brief($jumps['drops']));
    }

    public function testMonthLimitsValuesAndJumpsByArrival(): void
    {
        $records = Records::build(self::series(), 1);

        self::assertSame(1, $records['month']);
        self::assertSame(
            [[1, '2001-01-05', 50], [1, '2001-01-15', 50], [3, '2001-01-20', -10]],
            self::brief($records['fields']['current']['warm']),
        );
        // Der Sprung in den Januar kommt aus dem Dezember und zählt zum Januar.
        self::assertSame(2, $records['jumps']['n']);
        self::assertSame('2000-12-31', $records['jumps']['rises'][0]['from_date']);
        self::assertSame(1, $records['range']['n']);
    }

    public function testEmptySeriesHasNoRecords(): void
    {
        $records = Records::build(new ReadingSeries([]), 7);

        self::assertSame(['n' => 0, 'warm' => [], 'cold' => []], $records['fields']['max']);
        self::assertSame(['n' => 0, 'largest' => []], $records['range']);
        self::assertSame(['n' => 0, 'rises' => [], 'drops' => []], $records['jumps']);
    }

    public function testRankingKeepsTiesAtTheLimit(): void
    {
        $entries = [];
        foreach ([90, 80, 70, 60, 50, 40, 40, 40, 30] as $index => $value) {
            $entries[] = ['value_tenths' => $value, 'reading_date' => sprintf('2000-01-%02d', 20 - $index)];
        }

        $top = Ranking::top($entries, true, 6);

        self::assertSame([1, 2, 3, 4, 5, 6, 6, 6], array_column($top, 'rank'));
        // Bei Gleichstand steht der frühere Stichtag zuerst.
        self::assertSame(
            ['2000-01-13', '2000-01-14', '2000-01-15'],
            array_map(static fn (array $r): string => $r['entry']['reading_date'], array_slice($top, 5)),
        );
        self::assertSame([], Ranking::top([], false, 10));
    }

    public function testSlotIndexCountsAcrossMonthsAndYears(): void
    {
        self::assertSame(1, SlotIndex::of(self::reading('2001-01-05', 1, 0, 0, 0))
            - SlotIndex::of(self::reading('2000-12-31', 6, 0, 0, 0)));
        self::assertSame(1, SlotIndex::of(self::reading('2024-03-05', 1, 0, 0, 0))
            - SlotIndex::of(self::reading('2024-02-29', 6, 0, 0, 0)));
        self::assertSame(2, SlotIndex::of(self::reading('2000-01-15', 3, 0, 0, 0))
            - SlotIndex::of(self::reading('2000-01-05', 1, 0, 0, 0)));
    }
}
