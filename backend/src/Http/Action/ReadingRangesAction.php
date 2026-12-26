<?php

declare(strict_types=1);

namespace Gradmesser\Http\Action;

use Gradmesser\Capture\RangeTableService;
use Gradmesser\Http\JsonResponder;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * GET /readings/ranges: Spannen je Stichtag für die Plausibilität ohne Netz.
 */
final class ReadingRangesAction
{
    public function __construct(
        private readonly RangeTableService $service,
        private readonly JsonResponder $responder,
    ) {
    }

    public function __invoke(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        return $this->responder->respond($response, ['ranges' => $this->service->ranges()]);
    }
}
