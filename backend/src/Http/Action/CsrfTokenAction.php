<?php

declare(strict_types=1);

namespace Gradmesser\Http\Action;

use Gradmesser\Http\JsonResponder;
use Gradmesser\Http\Middleware\CsrfMiddleware;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Liefert das CSRF-Token, das die Oberfläche bei schreibenden Anfragen mitschickt.
 */
final class CsrfTokenAction
{
    public function __construct(private readonly JsonResponder $responder)
    {
    }

    public function __invoke(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        return $this->responder->respond($response, [
            CsrfMiddleware::NAME_KEY => $request->getAttribute(CsrfMiddleware::NAME_KEY),
            CsrfMiddleware::VALUE_KEY => $request->getAttribute(CsrfMiddleware::VALUE_KEY),
        ]);
    }
}
