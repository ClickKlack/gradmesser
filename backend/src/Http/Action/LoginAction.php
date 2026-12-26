<?php

declare(strict_types=1);

namespace Gradmesser\Http\Action;

use Gradmesser\Auth\AdminLogin;
use Gradmesser\Auth\AuthException;
use Gradmesser\Http\DeviceCookie;
use Gradmesser\Http\JsonResponder;
use Gradmesser\Http\RequestData;
use Gradmesser\Http\SessionPayload;
use Gradmesser\Security\AttemptLimiter;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;

/**
 * POST /session: Admin meldet sich mit Passwort an.
 */
final class LoginAction
{
    public function __construct(
        private readonly AdminLogin $login,
        private readonly AttemptLimiter $limiter,
        private readonly DeviceCookie $cookie,
        private readonly JsonResponder $responder,
        private readonly SessionPayload $payload,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function __invoke(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $ip = RequestData::clientIp($request);
        if ($this->limiter->isBlocked(AttemptLimiter::PASSWORD, $ip)) {
            return $this->responder->respond($response, ['code' => 'too_many_attempts'], 429);
        }
        try {
            $issued = $this->login->login(
                RequestData::field($request, 'password'),
                RequestData::field($request, 'label'),
            );
        } catch (AuthException $exception) {
            if ($exception->errorCode === AuthException::PASSWORD_INVALID) {
                $this->limiter->recordFailure(AttemptLimiter::PASSWORD, $ip);
                $this->logger->warning('Admin-Anmeldung abgelehnt');

                return $this->responder->respond($response, ['code' => $exception->errorCode], 401);
            }

            return $this->responder->respond($response, ['code' => $exception->errorCode], 422);
        }
        $this->logger->info('Admin angemeldet', ['device_id' => $issued->identity->device->id]);

        return $this->cookie->set(
            $this->responder->respond($response, $this->payload->for($issued->identity), 201),
            $issued->token,
        );
    }
}
