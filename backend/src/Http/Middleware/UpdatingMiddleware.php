<?php

declare(strict_types=1);

namespace Gradmesser\Http\Middleware;

use Gradmesser\Deploy\UpdateLock;
use Gradmesser\Http\JsonResponder;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Während Hochladen und Migration antwortet die App-Schnittstelle mit 503
 * (SPEC 13.7). Die App zeigt dann einen Hinweis und überträgt Ablesungen später,
 * wie bei einem Netzausfall.
 */
final class UpdatingMiddleware implements MiddlewareInterface
{
    /** Sekunden bis zum nächsten Versuch; ein Deployment dauert meist kürzer. */
    public const RETRY_AFTER = 60;

    public function __construct(
        private readonly UpdateLock $lock,
        private readonly ResponseFactoryInterface $responseFactory,
        private readonly JsonResponder $json,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if (!$this->lock->isActive()) {
            return $handler->handle($request);
        }

        return $this->json
            ->respond($this->responseFactory->createResponse(), ['code' => 'updating'], 503)
            ->withHeader('Retry-After', (string) self::RETRY_AFTER);
    }
}
