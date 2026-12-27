<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Statistics;

use Gradmesser\Statistics\Completeness;
use Gradmesser\Statistics\ReadingSeries;
use Gradmesser\Statistics\ReferencePeriod;
use Gradmesser\Statistics\TrendStatistics;
use PHPUnit\Framework\TestCase;

/**
 * Erfundene Reihe am 05.01. jedes Jahres, Referenz 1996 bis 1999, belastbar ab
 * einem Wert. Heute ist der 14.03.2002.
 */
final class TrendStatisticsTest extends TestCase
{
    /**
     * @param array<int, int|null> $values Jahr => Stichtagswert
     */
    private static function series(array $values): ReadingSeries
    {
        $readings = [];
        foreach ($values as $year => $value) {
            $readings[] = RecordsTest::reading(sprintf('%04d-01-05', $year), 1, $value, $value, $value);
        }

        return new ReadingSeries($readings);
    }

    /**
     * @return array<string, mixed>
     */
    private static function build(ReadingSeries $series, int $threshold = 1): array
    {
        return TrendStatistics::build(
            $series,
            new ReferencePeriod(1996, 1999),
            new Completeness($threshold),
            '2002-03-14',
        );
    }

    public function testAnomaliesAgainstReferenceMeanOfTheSlot(): void
    {
        // Referenzmittel (10 + 20 + 30 + 40) / 4 = 25.
        $trend = self::build(self::series([1996 => 10, 1997 => 20, 1998 => 30, 1999 => 40, 2001 => 55]));
        $years = array_column($trend['current']['years'], null, 'year');

        self::assertSame(['start_year' => 1996, 'end_year' => 1999], $trend['reference_period']);
        self::assertSame(1, $trend['year_threshold']);
        self::assertSame(2002, $trend['running_year']);
        self::assertEqualsWithDelta(-15.0, $years[1996]['anomaly_tenths'], 1e-9);
        self::assertEqualsWithDelta(30.0, $years[2001]['anomaly_tenths'], 1e-9);
        self::assertSame(1, $years[2001]['n']);
    }

    public function testEveryYearFrom1979IsListedAndGapsStayEmpty(): void
    {
        $years = self::build(self::series([1996 => 10, 1999 => 40]))['current']['years'];

        self::assertCount(24, $years);
        self::assertSame(1979, $years[0]['year']);
        self::assertSame(
            ['year' => 1997, 'anomaly_tenths' => null, 'n' => 0, 'reliable' => false, 'running' => false],
            $years[18],
        );
        self::assertSame(2002, $years[23]['year']);
        self::assertTrue($years[23]['running']);
    }

    public function testSlopePerDecadeFrom1996AndFrom1979(): void
    {
        // Gleichmäßig 1 Zehntel je Jahr wärmer, also 10 Zehntel je Jahrzehnt.
        $trend = self::build(self::series([1980 => -16, 1996 => 0, 1997 => 1, 1998 => 2, 1999 => 3, 2001 => 5]));
        [$since1996, $since1979] = $trend['current']['trends'];

        self::assertSame(1996, $since1996['start_year']);
        self::assertSame(5, $since1996['n_years']);
        self::assertEqualsWithDelta(10.0, $since1996['slope_tenths_per_decade'], 1e-9);
        self::assertSame(1979, $since1979['start_year']);
        self::assertSame(6, $since1979['n_years']);
        self::assertEqualsWithDelta(10.0, $since1979['slope_tenths_per_decade'], 1e-9);
        self::assertSame(1980, $since1979['line']['from_year']);
        self::assertSame(2001, $since1979['line']['to_year']);
        // Referenzmittel 1,5: 1980 liegt bei −17,5, 2001 bei 3,5.
        self::assertEqualsWithDelta(-17.5, $since1979['line']['from_tenths'], 1e-9);
        self::assertEqualsWithDelta(3.5, $since1979['line']['to_tenths'], 1e-9);
    }

    public function testRunningAndUnreliableYearsDoNotCount(): void
    {
        $readings = self::series([1996 => 0, 1997 => 10, 1998 => 20, 1999 => 30, 2002 => 500])->readings;
        // 1998 und 1999 bekommen einen zweiten Wert und sind damit belastbar ab zwei Werten.
        $readings[] = RecordsTest::reading('1998-01-10', 2, 20, 20, 20);
        $readings[] = RecordsTest::reading('1999-01-10', 2, 30, 30, 30);
        $trend = self::build(new ReadingSeries($readings), 2);

        self::assertSame(2, $trend['current']['reliable_years']);
        self::assertSame(2, $trend['current']['trends'][0]['n_years']);
        self::assertEqualsWithDelta(100.0, $trend['current']['trends'][0]['slope_tenths_per_decade'], 1e-9);
    }

    public function testFewerThanTwoYearsGiveNoTrend(): void
    {
        $trend = self::build(self::series([1996 => 10]));

        self::assertSame(
            ['start_year' => 1996, 'n_years' => 1, 'slope_tenths_per_decade' => null, 'line' => null],
            $trend['current']['trends'][0],
        );
    }

    public function testEmptySeries(): void
    {
        $trend = self::build(new ReadingSeries([]));

        self::assertSame(0, $trend['max']['reliable_years']);
        self::assertNull($trend['max']['years'][0]['anomaly_tenths']);
        self::assertSame(0, $trend['min']['trends'][1]['n_years']);
    }

    public function testZeroIsAValueAndNegativeAnomaliesWork(): void
    {
        $trend = self::build(self::series([1996 => 0, 1997 => 0, 1998 => -40, 1999 => 0]));
        $years = array_column($trend['min']['years'], null, 'year');

        self::assertEqualsWithDelta(10.0, $years[1996]['anomaly_tenths'], 1e-9);
        self::assertEqualsWithDelta(-30.0, $years[1998]['anomaly_tenths'], 1e-9);
    }
}
