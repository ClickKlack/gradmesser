<?php

declare(strict_types=1);

namespace Gradmesser\Http\Middleware;

use Gradmesser\Auth\DeviceAuthenticator;
use Gradmesser\Auth\Identity;
use Gradmesser\Http\DeviceCookie;
use Gradmesser\Http\JsonResponder;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Lässt nur angemeldete Geräte durch (SPEC 2: alle Seiten nur nach Anmeldung).
 */
final class AuthenticationMiddleware implements MiddlewareInterface
{
    public function __construct(
        private readonly DeviceAuthenticator $authenticator,
        private readonly DeviceCookie $cookie,
        private readonly ResponseFactoryInterface $responseFactory,
        private readonly JsonResponder $json,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $token = $this->cookie->read($request);
        $identity = $this->authenticator->authenticate($token);
        if ($identity === null || $token === null) {
            return $this->json->respond($this->responseFactory->createResponse(), ['code' => 'unauthenticated'], 401);
        }
        $response = $handler->handle($request->withAttribute(Identity::class, $identity));
        if (str_contains($response->getHeaderLine('Set-Cookie'), DeviceCookie::NAME . '=')) {
            return $response;
        }

        // Cookie bei jeder Nutzung erneuern, damit es mit der Kopplung mitwächst.
        return $this->cookie->set($response, $token);
    }
}
