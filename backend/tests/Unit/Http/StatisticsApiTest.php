<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Http;

use Gradmesser\Auth\Role;
use Gradmesser\Tests\Support\AppHarness;
use PHPUnit\Framework\TestCase;

/**
 * Auswertungen über GET /statistics/{view} (SPEC 7.3, 12). Heute ist der 14.03.2027.
 */
final class StatisticsApiTest extends TestCase
{
    private const PASSWORD = 'ein-langes-testpasswort';

    private AppHarness $app;

    protected function setUp(): void
    {
        $this->app = new AppHarness();
        $this->app->createUser('Sohn', Role::Admin, self::PASSWORD);
        $this->app->request('POST', '/api/v1/session', ['password' => self::PASSWORD, 'label' => 'PC']);
        $insert = $this->app->pdo->prepare(
            "INSERT INTO readings (reading_date, year, month, slot, current_tenths, min_tenths, max_tenths,
                source, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, 'import', 'x', 'x')"
        );
        $insert->execute(['2000-03-05', 2000, 3, 1, 40, -20, 90]);
        $insert->execute(['2026-03-05', 2026, 3, 1, 60, 0, 110]);
        $insert->execute(['2027-03-05', 2027, 3, 1, 50, -10, 100]);
        $insert->execute(['2027-03-10', 2027, 3, 2, -5, -30, 20]);
    }

    public function testMonth(): void
    {
        $response = $this->app->request('GET', '/api/v1/statistics/month?year=2027&month=3');

        self::assertSame(200, $response->getStatusCode());
        $month = AppHarness::json($response);
        self::assertSame(2027, $month['year']);
        self::assertTrue($month['running']);
        self::assertSame(['start_year' => 1996, 'end_year' => 2025], $month['reference_period']);
        self::assertSame(50, $month['slots'][0]['current_tenths']);
        self::assertSame(60, $month['slots'][0]['previous_current_tenths']);
        self::assertEquals(40, $month['slots'][0]['reference_current_tenths']);
        self::assertSame(2, $month['summary']['current']['n']);
        self::assertEquals(10, $month['summary']['current']['anomaly_tenths']);
    }

    public function testYear(): void
    {
        $year = AppHarness::json($this->app->request('GET', '/api/v1/statistics/year?year=2026'));

        self::assertSame(2026, $year['year']);
        self::assertFalse($year['running']);
        self::assertCount(72, $year['slots']);
        self::assertCount(12, $year['months']);
        self::assertSame(1, $year['summary']['max']['n']);
        self::assertSame(['2026-03-05'], $year['summary']['max']['warmest_dates']);
    }

    public function testRejectsInvalidPeriods(): void
    {
        foreach (
            [
            'month?year=2027',
            'month?year=2027&month=13',
            'month?year=2027&month=0',
            'month?year=2027&month=4',
            'month?year=1978&month=12',
            'month?year=abc&month=3',
            'year',
            'year?year=2028',
            'year?year=1978',
            'year?year=-1',
            'year?year=02027x',
            ] as $query
        ) {
            $response = $this->app->request('GET', '/api/v1/statistics/' . $query);

            self::assertSame(422, $response->getStatusCode(), $query);
            self::assertSame(['code' => 'invalid_period'], AppHarness::json($response), $query);
        }
    }

    public function testAllowsFirstAndCurrentMonth(): void
    {
        self::assertSame(200, $this->app->request('GET', '/api/v1/statistics/month?year=1979&month=1')
            ->getStatusCode());
        self::assertSame(200, $this->app->request('GET', '/api/v1/statistics/year?year=2027')->getStatusCode());
    }

    public function testUnknownView(): void
    {
        $response = $this->app->request('GET', '/api/v1/statistics/weather-lore?year=2027');

        self::assertSame(404, $response->getStatusCode());
        self::assertSame(['code' => 'not_found'], AppHarness::json($response));
    }

    public function testNeedsSignedInDevice(): void
    {
        $this->app->forgetCookies();

        self::assertSame(401, $this->app->request('GET', '/api/v1/statistics/year?year=2026')->getStatusCode());
    }

    public function testCountsTodayInLocalTime(): void
    {
        // 31.12.2026, 23:30 Uhr UTC ist in Berlin schon der 1. Januar 2027.
        $app = new AppHarness([], '2026-12-31T23:30:00Z');
        $app->createUser('Sohn', Role::Admin, self::PASSWORD);
        $app->request('POST', '/api/v1/session', ['password' => self::PASSWORD, 'label' => 'PC']);

        self::assertSame(200, $app->request('GET', '/api/v1/statistics/year?year=2027')->getStatusCode());
    }

    public function testRecords(): void
    {
        $response = $this->app->request('GET', '/api/v1/statistics/records');

        self::assertSame(200, $response->getStatusCode());
        $records = AppHarness::json($response);
        self::assertNull($records['month']);
        self::assertSame(4, $records['fields']['current']['n']);
        self::assertSame(
            ['rank' => 1, 'value_tenths' => 60, 'reading_date' => '2026-03-05'],
            $records['fields']['current']['warm'][0],
        );
        self::assertSame(-55, $records['jumps']['drops'][0]['value_tenths']);
    }

    public function testRecordsForOneMonth(): void
    {
        $response = $this->app->request('GET', '/api/v1/statistics/records?month=3');

        self::assertSame(3, AppHarness::json($response)['month']);
        $empty = AppHarness::json($this->app->request('GET', '/api/v1/statistics/records?month=7'));
        self::assertSame(0, $empty['fields']['current']['n']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidMonths(): iterable
    {
        yield 'null' => ['0'];
        yield 'dreizehn' => ['13'];
        yield 'Text' => ['juli'];
        yield 'leer' => [''];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('invalidMonths')]
    public function testRecordsRejectInvalidMonth(string $month): void
    {
        $response = $this->app->request('GET', '/api/v1/statistics/records?month=' . $month);

        self::assertSame(422, $response->getStatusCode());
        self::assertSame('invalid_period', AppHarness::json($response)['code']);
    }

    public function testMonthOverYears(): void
    {
        $response = $this->app->request('GET', '/api/v1/statistics/months?month=3');

        self::assertSame(200, $response->getStatusCode());
        $months = AppHarness::json($response);
        self::assertSame(3, $months['month']);
        // 1979 bis 2027, der März 2027 läuft noch.
        self::assertCount(49, $months['current']['years']);
        self::assertTrue($months['current']['years'][48]['running']);
        self::assertSame(4, $months['current']['summary']['n']);
    }

    public function testMonthOverYearsNeedsValidMonth(): void
    {
        foreach (['', '?month=13', '?month=x'] as $query) {
            $response = $this->app->request('GET', '/api/v1/statistics/months' . $query);
            self::assertSame(422, $response->getStatusCode(), $query);
            self::assertSame(['code' => 'invalid_period'], AppHarness::json($response));
        }
    }

    public function testSeasons(): void
    {
        $response = $this->app->request('GET', '/api/v1/statistics/seasons');

        self::assertSame(200, $response->getStatusCode());
        $seasons = AppHarness::json($response);
        self::assertSame(15, $seasons['season_threshold']);
        self::assertSame(['winter', 'spring', 'summer', 'autumn'], array_keys($seasons['seasons']));
        // Der Frühling 2027 hat am 1. März begonnen und läuft noch.
        $spring = $seasons['seasons']['spring']['current']['years'];
        self::assertSame(2027, $spring[48]['year']);
        self::assertTrue($spring[48]['running']);
        self::assertSame(2, $spring[48]['n']);
    }

    public function testDecades(): void
    {
        $response = $this->app->request('GET', '/api/v1/statistics/decades');

        self::assertSame(200, $response->getStatusCode());
        $decades = AppHarness::json($response)['decades'];
        self::assertSame([1970, 1980, 1990, 2000, 2010, 2020], array_column($decades, 'decade'));
        self::assertSame(1, $decades[3]['current']['n']);
        self::assertSame(3, $decades[5]['current']['n']);
    }

    public function testTrend(): void
    {
        $response = $this->app->request('GET', '/api/v1/statistics/trend');

        self::assertSame(200, $response->getStatusCode());
        $trend = AppHarness::json($response);
        self::assertSame(2027, $trend['running_year']);
        self::assertSame(58, $trend['year_threshold']);
        // 1979 bis 2027; das Jahr 2000 hat einen Wert, Referenzmittel des Stichtags 4,0 °C.
        self::assertCount(49, $trend['current']['years']);
        self::assertEquals(0, $trend['current']['years'][21]['anomaly_tenths']);
        self::assertEquals(20, $trend['current']['years'][47]['anomaly_tenths']);
        self::assertSame(0, $trend['current']['reliable_years']);
        self::assertNull($trend['current']['trends'][0]['slope_tenths_per_decade']);
    }

    public function testTrendFollowsChangedThreshold(): void
    {
        $this->app->request('PUT', '/api/v1/settings/analysis', [
            'reference_period' => ['start_year' => 1996, 'end_year' => 2025],
            'year_threshold' => 1,
        ]);

        $trend = AppHarness::json($this->app->request('GET', '/api/v1/statistics/trend'));

        // 2000 und 2026 zählen, 2027 läuft noch.
        self::assertSame(2, $trend['current']['reliable_years']);
        self::assertSame(1, $trend['year_threshold']);
    }

    public function testOverview(): void
    {
        $response = $this->app->request('GET', '/api/v1/statistics/overview');

        self::assertSame(200, $response->getStatusCode());
        $overview = AppHarness::json($response);
        self::assertSame(2027, $overview['years'][48]);
        // März 2027 hat nur zwei Werte und bleibt weiß.
        self::assertSame(['anomaly_tenths' => null, 'n' => 2], $overview['months']['current'][48][2]);
        // Gemeinsam mit 2026 nur der 5. März: 50 gegen 60.
        self::assertSame(1, $overview['year_to_date']['current']['paired_n']);
        self::assertEquals(-10, $overview['year_to_date']['current']['difference_tenths']);
    }

    public function testHeatmap(): void
    {
        $response = $this->app->request('GET', '/api/v1/statistics/heatmap');

        self::assertSame(200, $response->getStatusCode());
        $heatmap = AppHarness::json($response);
        self::assertSame(['start_year' => 1996, 'end_year' => 2025], $heatmap['reference_period']);
        self::assertSame(['year' => 2027, 'due' => 14], $heatmap['years'][48]);
        // 5. März ist Stichtag Nummer 13; Referenz 4,0 °C aus dem Jahr 2000.
        self::assertSame(50, $heatmap['current']['values'][48][12]);
        self::assertEquals(10, $heatmap['current']['anomalies'][48][12]);
        self::assertNull($heatmap['current']['anomalies'][48][13]);
    }

    public function testDistribution(): void
    {
        $response = $this->app->request('GET', '/api/v1/statistics/distribution');

        self::assertSame(200, $response->getStatusCode());
        $march = AppHarness::json($response)['current']['months'][2];
        self::assertSame(4, $march['n']);
        self::assertSame(-5, $march['min_tenths']);
        self::assertSame(60, $march['max_tenths']);
    }

    public function testCompleteness(): void
    {
        $response = $this->app->request('GET', '/api/v1/statistics/completeness');

        self::assertSame(200, $response->getStatusCode());
        $completeness = AppHarness::json($response);
        self::assertSame(2027, $completeness['years'][0]['year']);
        self::assertSame(2, $completeness['years'][0]['readings']);
        // Bis zum 14.03.2027: zwölf Stichtage im Januar und Februar, dazu der 5. und 10. März.
        self::assertSame(14, $completeness['years'][0]['expected']);
        self::assertCount(12, $completeness['years'][0]['missing']);
        self::assertSame(1979, $completeness['years'][48]['year']);
    }

    public function testFrostAndHeat(): void
    {
        $response = $this->app->request('GET', '/api/v1/statistics/frost');

        self::assertSame(200, $response->getStatusCode());
        $frost = AppHarness::json($response);
        self::assertSame(2027, $frost['years'][0]['year']);
        self::assertTrue($frost['years'][0]['running']);
        self::assertSame(2, $frost['years'][0]['frost']);
        // Heute ist der 14.03.2027: der Winter 2026/27 läuft.
        self::assertSame(2026, $frost['winters'][0]['start_year']);
        self::assertTrue($frost['winters'][0]['running']);
        self::assertSame('2027-03-05', $frost['winters'][0]['first_frost']);
        self::assertSame(2, $frost['runs']['frost'][0]['length']);
    }

    public function testRecordsNeedSignIn(): void
    {
        $this->app->forgetCookies();

        self::assertSame(401, $this->app->request('GET', '/api/v1/statistics/frost')->getStatusCode());
    }
}
