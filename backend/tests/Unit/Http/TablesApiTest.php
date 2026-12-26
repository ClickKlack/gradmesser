<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Http;

use Gradmesser\Auth\Role;
use Gradmesser\Tests\Support\AppHarness;
use PHPUnit\Framework\TestCase;

/**
 * Zahlentabellen über GET /tables/{view} (SPEC 7.6, 12). Heute ist der 14.03.2027.
 */
final class TablesApiTest extends TestCase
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
        $insert->execute(['2026-03-05', 2026, 3, 1, 60, 0, 310]);
        $insert->execute(['2027-03-05', 2027, 3, 1, 50, -10, 100]);
    }

    public function testMonthsWithDefaults(): void
    {
        $response = $this->app->request('GET', '/api/v1/tables/months');

        self::assertSame(200, $response->getStatusCode());
        $table = AppHarness::json($response);
        self::assertSame(['months', 1979, 2027, 2027, 'current', 'mean'], [
            $table['view'], $table['from'], $table['to'], $table['running_year'], $table['metric'],
            $table['statistic'],
        ]);
        self::assertSame(['start_year' => 1996, 'end_year' => 2025], $table['reference_period']);
        self::assertCount(12, $table['rows']);
        self::assertCount(49, $table['rows'][2]['cells']);
        self::assertEquals(50, $table['rows'][2]['cells'][48]['value']);
        self::assertEquals(40, $table['rows'][2]['usual']['value']);
        self::assertSame(3, $table['year_row']['total']['n']);
    }

    public function testMonthsForChosenMetricStatisticAndYears(): void
    {
        $table = AppHarness::json(
            $this->app->request('GET', '/api/v1/tables/months?metric=max&statistic=max&from=2026&to=2026'),
        );

        self::assertNull($table['running_year']);
        self::assertSame('max', $table['metric']);
        self::assertCount(1, $table['rows'][2]['cells']);
        self::assertEquals(310, $table['rows'][2]['cells'][0]['value']);
    }

    public function testDays(): void
    {
        $table = AppHarness::json($this->app->request('GET', '/api/v1/tables/days?metric=min&from=2026'));

        self::assertSame('days', $table['view']);
        self::assertCount(72, $table['rows']);
        self::assertSame([0, -10], array_column($table['rows'][12]['cells'], 'value'));
        self::assertArrayNotHasKey('statistic', $table);
    }

    public function testYears(): void
    {
        $table = AppHarness::json($this->app->request('GET', '/api/v1/tables/years?from=2026'));

        self::assertSame([2027, 2026], array_column($table['rows'], 'year'));
        self::assertSame(1, $table['rows'][1]['hot']);
        self::assertArrayNotHasKey('metric', $table);
    }

    public function testRejectsInvalidRequests(): void
    {
        foreach (
            [
            'months?metric=mean',
            'months?statistic=mode',
            'months?from=1978',
            'months?to=2028',
            'months?from=2027&to=2026',
            'months?from=20x6',
            'days?from[]=2026',
            ] as $query
        ) {
            $response = $this->app->request('GET', '/api/v1/tables/' . $query);

            self::assertSame(422, $response->getStatusCode(), $query);
            self::assertSame(['code' => 'invalid_request'], AppHarness::json($response), $query);
        }
    }

    public function testUnknownViewAndSignedOut(): void
    {
        self::assertSame(404, $this->app->request('GET', '/api/v1/tables/heatmap')->getStatusCode());
        $this->app->forgetCookies();
        self::assertSame(401, $this->app->request('GET', '/api/v1/tables/months')->getStatusCode());
    }
}
