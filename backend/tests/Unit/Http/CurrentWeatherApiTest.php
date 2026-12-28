<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Http;

use Gradmesser\Auth\Role;
use Gradmesser\Repository\CurrentWeatherRepository;
use Gradmesser\Repository\StationValueRepository;
use Gradmesser\Settings\StationSetting;
use Gradmesser\Station\StationId;
use Gradmesser\Station\WeatherReportId;
use Gradmesser\Tests\Support\AppHarness;
use PHPUnit\Framework\TestCase;

final class CurrentWeatherApiTest extends TestCase
{
    private const PASSWORD = 'ein-langes-testpasswort';

    private static function signedIn(): AppHarness
    {
        // 13:00 in Berlin; Zeitraum seit dem Stichtag 25.12.: 26. bis 28.12.
        $app = new AppHarness(now: '2026-12-28T12:00:00Z');
        $app->createUser('admin', Role::Admin, self::PASSWORD);
        $app->request('POST', '/api/v1/session', ['password' => self::PASSWORD, 'label' => 'PC']);

        return $app;
    }

    private static function setting(AppHarness $app): StationSetting
    {
        $setting = $app->service(StationSetting::class);
        self::assertInstanceOf(StationSetting::class, $setting);

        return $setting;
    }

    private static function weather(AppHarness $app): CurrentWeatherRepository
    {
        $weather = $app->service(CurrentWeatherRepository::class);
        self::assertInstanceOf(CurrentWeatherRepository::class, $weather);

        return $weather;
    }

    public function testNeedsSignedInDevice(): void
    {
        self::assertSame(401, (new AppHarness())->request('GET', '/api/v1/current-weather')->getStatusCode());
    }

    public function testNoStationGivesNoBlock(): void
    {
        $response = self::signedIn()->request('GET', '/api/v1/current-weather');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['current_weather' => null], AppHarness::json($response));
    }

    public function testCombinesTheStoredValues(): void
    {
        $app = self::signedIn();
        $setting = self::setting($app);
        $setting->setId(StationId::fromInput('42'));
        $setting->setName('Musterstadt-Süd');
        $setting->setWeatherReportId(WeatherReportId::fromInput('P0042'));
        $daily = $app->service(StationValueRepository::class);
        self::assertInstanceOf(StationValueRepository::class, $daily);
        $daily->saveDaily('00042', [
            ['value_date' => '2026-12-25', 'max_tenths' => 150, 'min_tenths' => -150],
            ['value_date' => '2026-12-26', 'max_tenths' => 51, 'min_tenths' => -23],
            ['value_date' => '2026-12-27', 'max_tenths' => 80, 'min_tenths' => 4],
        ]);
        $weather = self::weather($app);
        $weather->saveTemperatures('00042', [
            ['measured_at_utc' => '2026-12-28T11:50:00Z', 'temperature_tenths' => 64],
        ]);
        $weather->saveExtremes('00042', [
            // 22:50 UTC am 25.12. ist in Berlin noch der Stichtag und zählt nicht.
            ['measured_at_utc' => '2026-12-25T22:50:00Z', 'max_tenths' => 200, 'min_tenths' => -200],
            ['measured_at_utc' => '2026-12-28T11:50:00Z', 'max_tenths' => 66, 'min_tenths' => -30],
        ]);
        $weather->saveReports('P0042', [['observed_at_utc' => '2026-12-28T11:00:00Z', 'present_weather' => 4]]);

        self::assertSame(['current_weather' => [
            'station_name' => 'Musterstadt-Süd',
            'temperature' => ['tenths' => 64, 'measured_at' => '2026-12-28T11:50:00Z'],
            'period' => ['from' => '2026-12-26', 'min_tenths' => -30, 'max_tenths' => 80],
            'weather' => ['code' => 4, 'is_day' => true, 'observed_at' => '2026-12-28T11:00:00Z'],
        ]], AppHarness::json($app->request('GET', '/api/v1/current-weather')));
    }

    public function testWithoutReportIdThereIsNoSymbol(): void
    {
        $app = self::signedIn();
        self::setting($app)->setId(StationId::fromInput('42'));
        self::weather($app)->saveReports('P0042', [
            ['observed_at_utc' => '2026-12-28T11:00:00Z', 'present_weather' => 4],
        ]);

        $current = AppHarness::json($app->request('GET', '/api/v1/current-weather'))['current_weather'];

        self::assertIsArray($current);
        self::assertNull($current['weather']);
        self::assertNull($current['temperature']);
    }
}
