<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Http;

use Gradmesser\Auth\Role;
use Gradmesser\Repository\StationValueRepository;
use Gradmesser\Settings\StationSetting;
use Gradmesser\Station\StationId;
use Gradmesser\Tests\Support\AppHarness;
use PHPUnit\Framework\TestCase;

final class StationApiTest extends TestCase
{
    private const PASSWORD = 'ein-langes-testpasswort';

    private static function admin(): AppHarness
    {
        $app = new AppHarness();
        $app->createUser('admin', Role::Admin, self::PASSWORD);
        $app->request('POST', '/api/v1/session', ['password' => self::PASSWORD, 'label' => 'PC']);

        return $app;
    }

    public function testNeedsAdmin(): void
    {
        $app = new AppHarness();
        $app->createUser('recorder', Role::Recorder);

        self::assertSame(401, $app->request('GET', '/api/v1/admin/station')->getStatusCode());
        self::assertSame(401, $app->request('PUT', '/api/v1/admin/station', ['station_id' => '42'])->getStatusCode());
    }

    public function testNoStationAtFirst(): void
    {
        $response = self::admin()->request('GET', '/api/v1/admin/station');

        self::assertSame(['station_id' => null, 'weather_report_id' => null], AppHarness::json($response));
    }

    public function testNewStationWaitsForTheCron(): void
    {
        $response = self::admin()->request('PUT', '/api/v1/admin/station', ['station_id' => '42']);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(
            ['station_id' => '00042', 'station_name' => null, 'weather_report_id' => null, 'pending' => true,
                'historical_loaded_on' => null, 'daily' => 0, 'first_daily' => null, 'last_daily' => null,
                'hourly' => 0],
            AppHarness::json($response),
        );
    }

    public function testShowsWhatTheCronLoaded(): void
    {
        $app = self::admin();
        $app->request('PUT', '/api/v1/admin/station', ['station_id' => '42']);
        $setting = $app->service(StationSetting::class);
        self::assertInstanceOf(StationSetting::class, $setting);
        $setting->setName('Musterstadt-Süd');
        $setting->markHistoricalLoaded(StationId::fromInput('42'), '2027-03-14');
        $values = $app->service(StationValueRepository::class);
        self::assertInstanceOf(StationValueRepository::class, $values);
        $values->saveDaily('00042', [['value_date' => '1979-01-01', 'max_tenths' => 1, 'min_tenths' => 0]]);

        self::assertSame(
            ['station_id' => '00042', 'station_name' => 'Musterstadt-Süd', 'weather_report_id' => null,
                'pending' => false,
                'historical_loaded_on' => '2027-03-14', 'daily' => 1, 'first_daily' => '1979-01-01',
                'last_daily' => '1979-01-01', 'hourly' => 0],
            AppHarness::json($app->request('GET', '/api/v1/admin/station')),
        );
    }

    public function testEmptyRemovesTheStation(): void
    {
        $app = self::admin();
        $app->request('PUT', '/api/v1/admin/station', ['station_id' => '42']);

        foreach (['', null] as $empty) {
            self::assertSame(
                ['station_id' => null, 'weather_report_id' => null],
                AppHarness::json($app->request('PUT', '/api/v1/admin/station', ['station_id' => $empty])),
            );
        }
    }

    public function testInvalidIdIsRejected(): void
    {
        $app = self::admin();

        foreach (['123456', 'abc', 42] as $input) {
            $response = $app->request('PUT', '/api/v1/admin/station', ['station_id' => $input]);
            self::assertSame(422, $response->getStatusCode());
            self::assertSame(['code' => 'station_id_invalid'], AppHarness::json($response));
        }
    }

    public function testWeatherReportIdIsStoredInCapitals(): void
    {
        $app = self::admin();

        $response = $app->request(
            'PUT',
            '/api/v1/admin/station',
            ['station_id' => '42', 'weather_report_id' => ' a191_ '],
        );

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('A191_', AppHarness::json($response)['weather_report_id']);
        self::assertSame('A191_', AppHarness::json($app->request('GET', '/api/v1/admin/station'))['weather_report_id']);
    }

    public function testEmptyWeatherReportIdRemovesIt(): void
    {
        $app = self::admin();
        $app->request('PUT', '/api/v1/admin/station', ['station_id' => '42', 'weather_report_id' => '10488']);

        $response = $app->request('PUT', '/api/v1/admin/station', ['station_id' => '42', 'weather_report_id' => '']);

        self::assertNull(AppHarness::json($response)['weather_report_id']);
    }

    public function testInvalidWeatherReportIdChangesNothing(): void
    {
        $app = self::admin();
        $app->request('PUT', '/api/v1/admin/station', ['station_id' => '42', 'weather_report_id' => '10488']);

        foreach (['1048', '104880', '10-88', 10488] as $input) {
            $response = $app->request(
                'PUT',
                '/api/v1/admin/station',
                ['station_id' => '43', 'weather_report_id' => $input],
            );
            self::assertSame(422, $response->getStatusCode());
            self::assertSame(['code' => 'weather_report_id_invalid'], AppHarness::json($response));
        }
        $shown = AppHarness::json($app->request('GET', '/api/v1/admin/station'));
        self::assertSame(['00042', '10488'], [$shown['station_id'], $shown['weather_report_id']]);
    }
}
