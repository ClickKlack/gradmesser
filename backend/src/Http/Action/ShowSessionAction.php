<?php

declare(strict_types=1);

namespace Gradmesser\Http\Action;

use Gradmesser\Http\JsonResponder;
use Gradmesser\Http\RequestData;
use Gradmesser\Http\SessionPayload;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * GET /session: Wer ist auf diesem Gerät angemeldet?
 */
final class ShowSessionAction
{
    public function __construct(
        private readonly JsonResponder $responder,
        private readonly SessionPayload $payload,
    ) {
    }

    public function __invoke(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        return $this->responder->respond($response, $this->payload->for(RequestData::identity($request)));
    }
}
