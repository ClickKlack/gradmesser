<?php

declare(strict_types=1);

namespace Gradmesser\Http\Action\Admin;

use Gradmesser\Http\JsonResponder;
use Gradmesser\Http\RequestData;
use Gradmesser\Repository\StationValueRepository;
use Gradmesser\Settings\StationSetting;
use Gradmesser\Station\StationId;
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

    /** Leer entfernt die Station; der Vergleich verschwindet dann aus der App. */
    public function update(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $input = RequestData::field($request, 'station_id');
        try {
            $this->setting->setId(
                $input === null || $input === '' ? null : StationId::fromInput(is_string($input) ? $input : ''),
            );
        } catch (InvalidArgumentException $exception) {
            return $this->responder->respond($response, ['code' => $exception->getMessage()], 422);
        }

        return $this->responder->respond($response, $this->payload());
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(): array
    {
        $id = $this->setting->id();
        if ($id === null) {
            return ['station_id' => null];
        }
        $loaded = $this->setting->historicalLoadedOn($id);

        return [
            'station_id' => $id->value,
            'station_name' => $this->setting->name(),
            'pending' => $loaded === null,
            'historical_loaded_on' => $loaded,
            ...$this->values->summary($id->value),
        ];
    }
}
