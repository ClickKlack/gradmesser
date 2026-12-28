<?php

declare(strict_types=1);

namespace Gradmesser\Http\Action\Admin;

use Gradmesser\Http\JsonResponder;
use Gradmesser\Http\RequestData;
use Gradmesser\Repository\StationValueRepository;
use Gradmesser\Settings\StationSetting;
use Gradmesser\Station\StationId;
use Gradmesser\Station\WeatherReportId;
use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * GET und PUT /admin/station: die Wetterstation für den Vergleich (SPEC 7.5). Nur der
 * Admin trägt sie ein; den Namen und die Werte holt danach der Cron.
 */
final class StationAction
{
    public function __construct(
        private readonly StationSetting $setting,
        private readonly StationValueRepository $values,
        private readonly JsonResponder $responder,
    ) {
    }

    public function show(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        return $this->responder->respond($response, $this->payload());
    }

    /**
     * Leer entfernt die Station; der Vergleich verschwindet dann aus der App. Die
     * Kennung der Wettermeldung ist freiwillig und ohne sie fehlt nur das Wettersymbol.
     * Erst wenn beide Eingaben gültig sind, wird gespeichert.
     */
    public function update(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        try {
            $station = self::optional(RequestData::field($request, 'station_id'), StationId::fromInput(...));
            $report = self::optional(
                RequestData::field($request, 'weather_report_id'),
                WeatherReportId::fromInput(...),
            );
        } catch (InvalidArgumentException $exception) {
            return $this->responder->respond($response, ['code' => $exception->getMessage()], 422);
        }
        $this->setting->setId($station);
        $this->setting->setWeatherReportId($report);

        return $this->responder->respond($response, $this->payload());
    }

    /**
     * @template T
     * @param callable(string): T $parse
     * @return ?T
     */
    private static function optional(mixed $input, callable $parse): mixed
    {
        if ($input === null || $input === '') {
            return null;
        }

        return $parse(is_string($input) ? $input : '');
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(): array
    {
        $id = $this->setting->id();
        if ($id === null) {
            return ['station_id' => null, 'weather_report_id' => $this->setting->weatherReportId()?->value];
        }
        $loaded = $this->setting->historicalLoadedOn($id);

        return [
            'station_id' => $id->value,
            'station_name' => $this->setting->name(),
            'weather_report_id' => $this->setting->weatherReportId()?->value,
            'pending' => $loaded === null,
            'historical_loaded_on' => $loaded,
            ...$this->values->summary($id->value),
        ];
    }
}
