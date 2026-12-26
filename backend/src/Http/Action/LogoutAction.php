<?php

declare(strict_types=1);

namespace Gradmesser\Http\Action;

use Gradmesser\Auth\DeviceAuthenticator;
use Gradmesser\Http\DeviceCookie;
use Gradmesser\Http\RequestData;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * DELETE /session: Abmelden. Das Gerät wird gesperrt, das Token ist danach wertlos.
 */
final class LogoutAction
{
    public function __construct(
        private readonly DeviceAuthenticator $authenticator,
        private readonly DeviceCookie $cookie,
    ) {
    }

    public function __invoke(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $this->authenticator->signOut(RequestData::identity($request));

        return $this->cookie->clear($response->withStatus(204));
    }
}
