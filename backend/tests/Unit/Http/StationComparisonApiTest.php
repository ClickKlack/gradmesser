<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Http;

use Gradmesser\Auth\Role;
use Gradmesser\Repository\StationValueRepository;
use Gradmesser\Settings\StationSetting;
use Gradmesser\Station\StationId;
use Gradmesser\Tests\Support\AppHarness;
use PHPUnit\Framework\TestCase;

/**
 * Vergleich mit der Wetterstation in A1, A2, A3 und A6 (SPEC 7.5). Heute ist der 14.03.2027.
 */
final class StationComparisonApiTest extends TestCase
{
    private const PASSWORD = 'ein-langes-testpasswort';

    private AppHarness $app;

    protected function setUp(): void
    {
        $this->app = new AppHarness();
        $this->app->createUser('admin', Role::Admin, self::PASSWORD);
        $this->app->request('POST', '/api/v1/session', ['password' => self::PASSWORD, 'label' => 'PC']);
        $insert = $this->app->pdo->prepare(
            "INSERT INTO readings (reading_date, year, month, slot, current_tenths, min_tenths, max_tenths,
                read_on, reading_time, source, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'app', 'x', 'x')"
        );
        $insert->execute(['2027-03-05', 2027, 3, 1, 50, -10, 100, '2027-03-05', '17:00']);
        $insert->execute(['2027-03-10', 2027, 3, 2, -5, -30, 20, null, null]);
        $insert->execute(['2026-03-05', 2026, 3, 1, 60, 0, 110, '2026-03-05', '16:40']);
    }

    private function addStation(): void
    {
        $setting = $this->app->service(StationSetting::class);
        self::assertInstanceOf(StationSetting::class, $setting);
        $setting->setId(StationId::fromInput('42'));
        $setting->setName('Musterstadt-Süd');
        $values = $this->app->service(StationValueRepository::class);
        self::assertInstanceOf(StationValueRepository::class, $values);
        $days = [];
        foreach (['2026-03', '2027-03'] as $month) {
            for ($day = 1; $day <= 10; $day++) {
                $days[] = ['value_date' => sprintf('%s-%02d', $month, $day), 'max_tenths' => 80 + $day,
                    'min_tenths' => -$day];
            }
        }
        $values->saveDaily('00042', $days);
        $values->saveHourly('00042', [
            ['measured_at_utc' => '2027-03-05T16:00:00Z', 'temperature_tenths' => 42],
            ['measured_at_utc' => '2026-03-05T16:00:00Z', 'temperature_tenths' => 70],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function get(string $path): array
    {
        $response = $this->app->request('GET', '/api/v1/' . $path);
        self::assertSame(200, $response->getStatusCode());

        return AppHarness::json($response);
    }

    public function testWithoutStationThereIsNoComparison(): void
    {
        self::assertNull($this->get('statistics/month?year=2027&month=3')['station']);
        self::assertArrayNotHasKey('station_max_tenths', $this->get('statistics/month?year=2027&month=3')['slots'][0]);
        self::assertNull($this->get('statistics/year?year=2027')['station']);
        $months = $this->get('statistics/months?month=3');
        self::assertNull($months['station']);
        self::assertArrayNotHasKey('station_mean_tenths', $months['max']['years'][0]);
        self::assertNull($this->get('readings/2027-03-05')['station']);
    }

    public function testDayShowsStationAndDifference(): void
    {
        $this->addStation();

        self::assertSame(
            [
                'station_id' => '00042',
                'station_name' => 'Musterstadt-Süd',
                'current' => ['station_tenths' => 42, 'difference_tenths' => 8],
                // 1. bis 5. März
                'min' => ['station_tenths' => -5, 'difference_tenths' => -5],
                'max' => ['station_tenths' => 85, 'difference_tenths' => 15],
            ],
            $this->get('readings/2027-03-05')['station'],
        );
    }

    public function testDayWithoutTimeOrReading(): void
    {
        $this->addStation();

        $station = $this->get('readings/2027-03-10')['station'];
        self::assertSame(['station_tenths' => null, 'difference_tenths' => null], $station['current']);
        self::assertSame(['station_tenths' => 90, 'difference_tenths' => -70], $station['max']);

        $empty = $this->get('readings/2027-03-15')['station'];
        self::assertSame(['station_tenths' => null, 'difference_tenths' => null], $empty['max']);
    }

    public function testMonthAndYearCarryStationPerSlot(): void
    {
        $this->addStation();

        $month = $this->get('statistics/month?year=2027&month=3');
        self::assertSame(['station_id' => '00042', 'station_name' => 'Musterstadt-Süd'], $month['station']);
        self::assertSame(42, $month['slots'][0]['station_current_tenths']);
        self::assertSame(85, $month['slots'][0]['station_max_tenths']);
        self::assertSame(-10, $month['slots'][1]['station_min_tenths']);
        self::assertNull($month['slots'][2]['station_max_tenths']);

        $year = $this->get('statistics/year?year=2026');
        self::assertSame(70, $year['slots'][12]['station_current_tenths']);
        self::assertNull($year['slots'][0]['station_max_tenths']);
    }

    public function testMonthOverYearsPairsStationWithOwnDays(): void
    {
        $this->addStation();

        $months = $this->get('statistics/months?month=3');
        $years = array_column($months['max']['years'], null, 'year');

        self::assertSame(['station_id' => '00042', 'station_name' => 'Musterstadt-Süd'], $months['station']);
        self::assertEquals(87.5, $years[2027]['station_mean_tenths']);
        self::assertSame(2, $years[2027]['station_n']);
        self::assertEquals(85, $years[2026]['station_mean_tenths']);
        self::assertNull($years[1979]['station_mean_tenths']);
        self::assertSame(0, $years[1979]['station_n']);
    }

    public function testStationViewWithoutStation(): void
    {
        self::assertSame(['station' => null, 'year' => 2027], $this->get('statistics/station?year=2027'));
    }

    public function testStationViewComparesTheYear(): void
    {
        $this->addStation();

        $view = $this->get('statistics/station?year=2027');

        self::assertSame(['station_id' => '00042', 'station_name' => 'Musterstadt-Süd'], $view['station']);
        self::assertCount(72, $view['slots']);
        self::assertSame(8, $view['slots'][12]['anomaly_current_tenths']);
        self::assertSame(15, $view['slots'][12]['anomaly_max_tenths']);
        // Der 05.03. hat keine vorige Ablesung und zählt nicht, der 10.03. schon.
        self::assertTrue($view['slots'][12]['previous_missing']);
        self::assertSame(['mean_tenths' => -70, 'median_tenths' => -70, 'n' => 1], $view['months'][2]['max']);
        self::assertSame(1979, $view['years'][0]['year']);
        self::assertSame(2027, $view['years'][48]['year']);
        self::assertSame([['reading_date' => '2027-03-10', 'own_tenths' => 20, 'station_tenths' => 90,
            'anomaly_tenths' => -70]], $view['largest']['max']);
    }

    public function testStationViewNeedsValidYear(): void
    {
        foreach (['', '?year=1978', '?year=2028', '?year=abc'] as $query) {
            $response = $this->app->request('GET', '/api/v1/statistics/station' . $query);
            self::assertSame(422, $response->getStatusCode());
        }
    }
}
