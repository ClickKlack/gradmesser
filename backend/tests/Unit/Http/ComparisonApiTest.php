<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Http;

use Gradmesser\Auth\Role;
use Gradmesser\Tests\Support\AppHarness;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Vergleiche über GET /statistics/compare-years und /compare-periods (SPEC 7.3).
 * Heute ist der 14.03.2027.
 */
final class ComparisonApiTest extends TestCase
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
        $insert->execute(['1979-03-05', 1979, 3, 1, 40, -20, 90]);
        $insert->execute(['2026-03-05', 2026, 3, 1, 60, 0, 110]);
        $insert->execute(['2027-03-05', 2027, 3, 1, 50, -10, 100]);
    }

    public function testCompareYears(): void
    {
        $response = $this->app->request('GET', '/api/v1/statistics/compare-years?years=2027,2026,1979');

        self::assertSame(200, $response->getStatusCode());
        $result = AppHarness::json($response);
        self::assertSame([2027, 2026, 1979], $result['years']);
        $march = $result['current']['months'][2]['years'];
        self::assertEquals(50, $march[0]['mean_tenths']);
        self::assertEquals(10, $march[1]['difference_tenths']);
        self::assertEquals(-10, $march[2]['difference_tenths']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidYears(): iterable
    {
        yield 'fehlt' => [''];
        yield 'nur eines' => ['?years=2026'];
        yield 'sechs' => ['?years=2021,2022,2023,2024,2025,2026'];
        yield 'doppelt' => ['?years=2026,2026'];
        yield 'vor 1979' => ['?years=1978,2026'];
        yield 'Zukunft' => ['?years=2026,2028'];
        yield 'Leerzeichen' => ['?years=2026,%202025'];
        yield 'Text' => ['?years=heute,gestern'];
    }

    #[DataProvider('invalidYears')]
    public function testRejectsInvalidYears(string $query): void
    {
        $response = $this->app->request('GET', '/api/v1/statistics/compare-years' . $query);

        self::assertSame(422, $response->getStatusCode());
        self::assertSame(['code' => 'invalid_period'], AppHarness::json($response));
    }

    public function testComparePeriods(): void
    {
        $response = $this->app->request('GET', '/api/v1/statistics/compare-periods?a=1979-1988&b=2026-2027');

        self::assertSame(200, $response->getStatusCode());
        $result = AppHarness::json($response);
        self::assertSame(['start_year' => 1979, 'end_year' => 1988], $result['a']);
        $march = $result['max']['months'][2];
        self::assertEquals(90, $march['a']['mean_tenths']);
        self::assertEquals(105, $march['b']['mean_tenths']);
        self::assertEquals(15, $march['difference_mean_tenths']);
    }

    public function testSingleYearIsASpanToo(): void
    {
        $response = $this->app->request('GET', '/api/v1/statistics/compare-periods?a=1979-1979&b=2027-2027');

        self::assertSame(200, $response->getStatusCode());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidPeriods(): iterable
    {
        yield 'fehlt' => [''];
        yield 'nur A' => ['?a=1979-1988'];
        yield 'umgekehrt' => ['?a=1988-1979&b=2016-2025'];
        yield 'vor 1979' => ['?a=1970-1988&b=2016-2025'];
        yield 'Zukunft' => ['?a=1979-1988&b=2016-2030'];
        yield 'ein Jahr ohne Bis' => ['?a=1979&b=2016-2025'];
    }

    #[DataProvider('invalidPeriods')]
    public function testRejectsInvalidPeriods(string $query): void
    {
        $response = $this->app->request('GET', '/api/v1/statistics/compare-periods' . $query);

        self::assertSame(422, $response->getStatusCode());
        self::assertSame(['code' => 'invalid_period'], AppHarness::json($response));
    }

    public function testNeedsSignedInDevice(): void
    {
        $this->app->forgetCookies();

        self::assertSame(401, $this->app->request('GET', '/api/v1/statistics/compare-years?years=2026,2027')
            ->getStatusCode());
        self::assertSame(401, $this->app->request('GET', '/api/v1/statistics/compare-periods?a=1979-1980&b=2026-2027')
            ->getStatusCode());
    }
}
