<?php

declare(strict_types=1);

namespace Gradmesser\Http\Middleware;

use Gradmesser\Http\Csrf\CsrfStorage;
use Gradmesser\Http\JsonResponder;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Slim\Csrf\Guard;

/**
 * CSRF-Schutz für alle schreibenden Anfragen (SPEC 11) mit slim/csrf.
 *
 * Das Token bleibt für die ganze Session gleich, damit die Oberfläche es nur
 * einmal holen muss. Es steht im JSON-Rumpf als csrf_name und csrf_value.
 */
final class CsrfMiddleware implements MiddlewareInterface
{
    public const NAME_KEY = 'csrf_name';
    public const VALUE_KEY = 'csrf_value';

    public function __construct(
        private readonly ResponseFactoryInterface $responseFactory,
        private readonly CsrfStorage $storage,
        private readonly JsonResponder $json,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $storage = &$this->storage->tokens();
        $guard = new Guard($this->responseFactory, 'csrf', $storage, null, 200, 16, true);
        $guard->setFailureHandler(
            fn (): ResponseInterface => $this->json->respond(
                $this->responseFactory->createResponse(),
                ['code' => 'csrf_failed'],
                403,
            )
        );

        return $guard->process($request, $handler);
    }
}
