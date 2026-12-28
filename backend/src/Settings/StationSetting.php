<?php

declare(strict_types=1);

namespace Gradmesser\Settings;

use Gradmesser\Repository\SettingsRepository;
use Gradmesser\Station\StationId;
use Gradmesser\Station\WeatherReportId;

/**
 * Die Wetterstation für den Vergleich (SPEC 7.5). Die ID trägt der Admin ein, den
 * Namen liest der Abruf aus den Metadaten des DWD. Vermerkt wird auch, wann das
 * historische Archiv für welche Station zuletzt geladen wurde. Dazu kommt auf
 * Wunsch die Kennung der Wettermeldung für das Wettersymbol der Startseite.
 */
final class StationSetting
{
    public const KEY_ID = 'station_id';
    public const KEY_NAME = 'station_name';
    public const KEY_HISTORICAL = 'station_historical_loaded';
    public const KEY_WEATHER_REPORT = 'weather_report_id';

    public function __construct(private readonly SettingsRepository $settings)
    {
    }

    public function id(): ?StationId
    {
        $value = $this->text(self::KEY_ID);

        return $value === null ? null : StationId::fromInput($value);
    }

    public function name(): ?string
    {
        return $this->text(self::KEY_NAME);
    }

    /**
     * Eine neue Station braucht ihr historisches Archiv; der Name kommt mit dem Abruf.
     * Leer heißt: kein Vergleich.
     */
    public function setId(?StationId $id): void
    {
        if ($id?->value === $this->id()?->value) {
            return;
        }
        $this->settings->set(self::KEY_ID, $id === null ? '' : $id->value);
        $this->settings->set(self::KEY_NAME, '');
    }

    public function setName(string $name): void
    {
        $this->settings->set(self::KEY_NAME, trim($name));
    }

    /** Tag des letzten historischen Abrufs für diese Station, sonst NULL. */
    public function historicalLoadedOn(StationId $id): ?string
    {
        $value = $this->text(self::KEY_HISTORICAL);
        if ($value === null || !str_starts_with($value, $id->value . ' ')) {
            return null;
        }

        return substr($value, strlen($id->value) + 1);
    }

    public function markHistoricalLoaded(StationId $id, string $date): void
    {
        $this->settings->set(self::KEY_HISTORICAL, $id->value . ' ' . $date);
    }

    public function weatherReportId(): ?WeatherReportId
    {
        $value = $this->text(self::KEY_WEATHER_REPORT);

        return $value === null ? null : WeatherReportId::fromInput($value);
    }

    /** Leer heißt: kein Wettersymbol, Temperaturen gibt es trotzdem. */
    public function setWeatherReportId(?WeatherReportId $id): void
    {
        $this->settings->set(self::KEY_WEATHER_REPORT, $id === null ? '' : $id->value);
    }

    private function text(string $key): ?string
    {
        $value = $this->settings->get($key);

        return $value === null || $value === '' ? null : $value;
    }
}
