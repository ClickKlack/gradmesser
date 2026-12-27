<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Statistics;

use Gradmesser\Statistics\Completeness;
use Gradmesser\Statistics\ReadingSeries;
use Gradmesser\Statistics\ReferencePeriod;
use Gradmesser\Statistics\SeasonStatistics;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Erfundene Werte, Referenz 1979 bis 1980, heute ist der 20.07.1981. Bei einem
 * Jahres-Schwellwert von 8 zählt eine Jahreszeit ab 2 Werten.
 */
final class SeasonStatisticsTest extends TestCase
{
    /**
     * @return array<string, mixed>
     */
    private static function build(): array
    {
        $r = static fn (string $date, int $value) => RecordsTest::reading($date, 1, $value, $value, $value);

        return SeasonStatistics::build(new ReadingSeries([
            $r('1979-01-05', -10),
            $r('1979-12-05', -20),
            $r('1980-01-05', -40),
            $r('1980-07-05', 200),
            $r('1980-08-05', 220),
            $r('1981-06-05', 250),
            $r('1981-07-05', 250),
        ]), new ReferencePeriod(1979, 1980), new Completeness(8), '1981-07-20');
    }

    /**
     * @return iterable<string, array{int, int}>
     */
    public static function thresholds(): iterable
    {
        yield 'Standard 58' => [58, 15];
        yield 'alle 72' => [72, 18];
        yield 'einer' => [1, 1];
        yield 'genau ein Viertel' => [36, 9];
    }

    #[DataProvider('thresholds')]
    public function testSeasonThresholdIsShareOfYearThreshold(int $year, int $season): void
    {
        self::assertSame($season, SeasonStatistics::threshold(new Completeness($year)));
    }

    public function testWinterIsCountedForTheYearOfJanuary(): void
    {
        $result = self::build();
        $winter = $result['seasons']['winter']['current']['years'];

        self::assertSame(2, $result['season_threshold']);
        self::assertSame([1979, 1980, 1981], array_column($winter, 'year'));
        self::assertSame(1, $winter[0]['n']);
        self::assertFalse($winter[0]['reliable']);
        self::assertSame(-30.0, $winter[1]['mean_tenths']);
        self::assertTrue($winter[1]['reliable']);
        self::assertSame(0, $winter[2]['n']);
    }

    public function testAnomalyAgainstTheSameSlotsInTheReference(): void
    {
        $winter = self::build()['seasons']['winter']['min']['years'];

        // Dezember: −20 gegen −20; Januar: −40 gegen (−10 − 40) / 2 = −25. Mittel (0 − 15) / 2.
        self::assertEqualsWithDelta(-7.5, $winter[1]['anomaly_tenths'], 1e-9);
    }

    public function testRunningAndFutureSeasons(): void
    {
        $seasons = self::build()['seasons'];
        $summer = $seasons['summer']['max'];

        self::assertTrue($summer['years'][2]['running']);
        self::assertFalse($summer['years'][1]['running']);
        self::assertSame([['rank' => 1, 'year' => 1980, 'mean_tenths' => 210.0]], $summer['ranking']);
        // Der Herbst 1981 hat noch nicht begonnen.
        self::assertSame([1979, 1980], array_column($seasons['autumn']['max']['years'], 'year'));
        self::assertSame([1979, 1980, 1981], array_column($seasons['spring']['max']['years'], 'year'));
    }

    public function testReferenceUsesSeasonsOfReferenceYears(): void
    {
        $reference = self::build()['seasons']['winter']['current']['reference'];

        self::assertSame(3, $reference['n']);
        self::assertEqualsWithDelta(-70 / 3, $reference['mean_tenths'], 1e-9);
    }
}
