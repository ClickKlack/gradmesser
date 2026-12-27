<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Statistics;

use Gradmesser\Statistics\Completeness;
use Gradmesser\Statistics\DecadeStatistics;
use Gradmesser\Statistics\ReadingSeries;
use Gradmesser\Statistics\ReferencePeriod;
use PHPUnit\Framework\TestCase;

/**
 * Erfundene Werte, Referenz 1979 bis 1985, heute ist der 14.03.2001, belastbar ab zwei Werten.
 */
final class DecadeStatisticsTest extends TestCase
{
    /**
     * @return array<string, mixed>
     */
    private static function build(): array
    {
        $r = static fn (string $date, int $slot, int $value)
            => RecordsTest::reading($date, $slot, $value, $value, $value);

        return DecadeStatistics::build(new ReadingSeries([
            $r('1979-01-05', 1, 10),
            $r('1979-01-10', 2, 20),
            $r('1985-01-05', 1, 30),
            $r('1985-01-10', 2, 50),
            $r('1986-01-05', 1, -10),
            $r('2000-01-05', 1, 40),
            $r('2000-01-10', 2, 40),
            $r('2001-01-05', 1, 0),
        ]), new ReferencePeriod(1979, 1985), new Completeness(2), '2001-03-14');
    }

    public function testDecadesFromSeventiesToRunningOne(): void
    {
        $result = self::build();
        $decades = $result['decades'];

        self::assertSame(2, $result['year_threshold']);
        self::assertSame([1970, 1980, 1990, 2000], array_column($decades, 'decade'));
        self::assertSame([1979, 1979], [$decades[0]['from_year'], $decades[0]['to_year']]);
        self::assertSame([2000, 2001], [$decades[3]['from_year'], $decades[3]['to_year']]);
        self::assertSame([false, false, false, true], array_column($decades, 'running'));
    }

    public function testExpectedReadingDatesUpToToday(): void
    {
        $decades = self::build()['decades'];

        self::assertSame(72, $decades[0]['expected']);
        self::assertSame(720, $decades[1]['expected']);
        // 2000 ganz, 2001 bis 14.03.: sechs im Januar, sechs im Februar, 5. und 10. März.
        self::assertSame(86, $decades[3]['expected']);
    }

    public function testFiguresOverAllValues(): void
    {
        $decades = self::build()['decades'];
        $seventies = $decades[0]['current'];
        $eighties = $decades[1]['max'];

        self::assertSame(2, $seventies['n']);
        self::assertSame(15.0, $seventies['mean_tenths']);
        self::assertEqualsWithDelta(sqrt(50), $seventies['standard_deviation_tenths'], 1e-9);
        self::assertSame(3, $eighties['n']);
        self::assertEqualsWithDelta(70 / 3, $eighties['mean_tenths'], 1e-9);
        self::assertSame(-10, $eighties['min_tenths']);
        // Abweichungen 30 − 20, 50 − 35 und −10 − 20.
        self::assertEqualsWithDelta(-5 / 3, $eighties['anomaly_tenths'], 1e-9);
    }

    public function testReliableYearsLeaveOutTheRunningYear(): void
    {
        $decades = self::build()['decades'];

        self::assertSame(1, $decades[0]['min']['reliable_years']);
        self::assertSame(1, $decades[1]['min']['reliable_years']);
        self::assertSame(0, $decades[2]['min']['reliable_years']);
        self::assertSame(1, $decades[3]['min']['reliable_years']);
    }

    public function testEmptyDecadeHasNoFigures(): void
    {
        $nineties = self::build()['decades'][2]['current'];

        self::assertSame(0, $nineties['n']);
        self::assertNull($nineties['mean_tenths']);
        self::assertNull($nineties['standard_deviation_tenths']);
        self::assertNull($nineties['anomaly_tenths']);
    }
}
