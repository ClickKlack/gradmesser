<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Settings;

use Gradmesser\Repository\SettingsRepository;
use Gradmesser\Settings\StationSetting;
use Gradmesser\Station\StationId;
use Gradmesser\Station\WeatherReportId;
use Gradmesser\Tests\Support\FixedClock;
use Gradmesser\Tests\Support\TestDatabase;
use PHPUnit\Framework\TestCase;

final class StationSettingTest extends TestCase
{
    private StationSetting $setting;

    protected function setUp(): void
    {
        $this->setting = new StationSetting(
            new SettingsRepository(TestDatabase::create(), FixedClock::at('2026-12-28T10:00:00Z')),
        );
    }

    public function testEmptyAtFirst(): void
    {
        self::assertNull($this->setting->id());
        self::assertNull($this->setting->name());
    }

    public function testNewStationForgetsNameAndHistoricalLoad(): void
    {
        $first = StationId::fromInput('42');
        $this->setting->setId($first);
        $this->setting->setName(' Musterstadt-Süd ');
        $this->setting->markHistoricalLoaded($first, '2026-12-28');

        self::assertSame('00042', $this->setting->id()?->value);
        self::assertSame('Musterstadt-Süd', $this->setting->name());
        self::assertSame('2026-12-28', $this->setting->historicalLoadedOn($first));

        $second = StationId::fromInput('43');
        $this->setting->setId($second);

        self::assertNull($this->setting->name());
        self::assertNull($this->setting->historicalLoadedOn($second));
    }

    public function testSavingTheSameStationKeepsEverything(): void
    {
        $id = StationId::fromInput('42');
        $this->setting->setId($id);
        $this->setting->setName('Musterstadt-Süd');
        $this->setting->markHistoricalLoaded($id, '2026-12-28');

        $this->setting->setId(StationId::fromInput('00042'));

        self::assertSame('Musterstadt-Süd', $this->setting->name());
        self::assertSame('2026-12-28', $this->setting->historicalLoadedOn($id));
    }

    public function testRemovingTheStation(): void
    {
        $this->setting->setId(StationId::fromInput('42'));

        $this->setting->setId(null);

        self::assertNull($this->setting->id());
        self::assertNull($this->setting->name());
    }

    public function testHistoricalLoadBelongsToItsStation(): void
    {
        $this->setting->markHistoricalLoaded(StationId::fromInput('42'), '2026-12-28');

        self::assertNull($this->setting->historicalLoadedOn(StationId::fromInput('4')));
    }

    public function testWeatherReportIdIsOptional(): void
    {
        self::assertNull($this->setting->weatherReportId());

        $this->setting->setWeatherReportId(WeatherReportId::fromInput('a191_'));
        self::assertSame('A191_', $this->setting->weatherReportId()?->value);

        $this->setting->setWeatherReportId(null);
        self::assertNull($this->setting->weatherReportId());
    }

    public function testNewStationKeepsTheWeatherReportId(): void
    {
        $this->setting->setWeatherReportId(WeatherReportId::fromInput('10488'));

        $this->setting->setId(StationId::fromInput('43'));

        self::assertSame('10488', $this->setting->weatherReportId()?->value);
    }
}
