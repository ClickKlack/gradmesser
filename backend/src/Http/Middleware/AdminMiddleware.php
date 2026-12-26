<?php

declare(strict_types=1);

namespace Gradmesser\Http\Middleware;

use Gradmesser\Http\JsonResponder;
use Gradmesser\Http\RequestData;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Nur für den Admin. Läuft immer nach AuthenticationMiddleware.
 */
final class AdminMiddleware implements MiddlewareInterface
{
    public function __construct(
        private readonly ResponseFactoryInterface $responseFactory,
        private readonly JsonResponder $json,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if (!RequestData::identity($request)->isAdmin()) {
            return $this->json->respond($this->responseFactory->createResponse(), ['code' => 'forbidden'], 403);
        }

        return $handler->handle($request);
    }
}
