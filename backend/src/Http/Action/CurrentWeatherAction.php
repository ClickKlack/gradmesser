<?php

declare(strict_types=1);

namespace Gradmesser\Http\Action;

use Gradmesser\Http\JsonResponder;
use Gradmesser\Statistics\CurrentWeatherService;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * GET /current-weather: das aktuelle Wetter der Station für die Startseite (SPEC 7.5).
 * Ohne Station ist current_weather NULL und die Startseite zeigt keinen Block.
 */
final class CurrentWeatherAction
{
    public function __construct(
        private readonly CurrentWeatherService $service,
        private readonly JsonResponder $responder,
    ) {
    }

    public function __invoke(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        return $this->responder->respond($response, ['current_weather' => $this->service->current()]);
    }
}
