<?php

declare(strict_types=1);

namespace Gradmesser\Http\Action;

use Gradmesser\Capture\DueStatusService;
use Gradmesser\Http\JsonResponder;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * GET /due: Was ist fällig? Nur für angemeldete Geräte, anders als /status.
 */
final class DueStatusAction
{
    public function __construct(
        private readonly DueStatusService $service,
        private readonly JsonResponder $responder,
    ) {
    }

    public function __invoke(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        return $this->responder->respond($response, $this->service->status());
    }
}
