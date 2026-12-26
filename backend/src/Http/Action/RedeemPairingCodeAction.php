<?php

declare(strict_types=1);

namespace Gradmesser\Http\Action;

use Gradmesser\Auth\AuthException;
use Gradmesser\Auth\PairingService;
use Gradmesser\Http\DeviceCookie;
use Gradmesser\Http\JsonResponder;
use Gradmesser\Http\RequestData;
use Gradmesser\Http\SessionPayload;
use Gradmesser\Mail\AdminNotifier;
use Gradmesser\Security\AttemptLimiter;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;

/**
 * POST /pairing: Code einlösen und dieses Gerät anmelden.
 */
final class RedeemPairingCodeAction
{
    public function __construct(
        private readonly PairingService $pairing,
        private readonly AttemptLimiter $limiter,
        private readonly DeviceCookie $cookie,
        private readonly JsonResponder $responder,
        private readonly SessionPayload $payload,
        private readonly LoggerInterface $logger,
        private readonly AdminNotifier $notifier,
    ) {
    }

    public function __invoke(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $ip = RequestData::clientIp($request);
        if ($this->limiter->isBlocked(AttemptLimiter::PAIRING, $ip)) {
            return $this->responder->respond($response, ['code' => 'too_many_attempts'], 429);
        }
        $code = RequestData::field($request, 'code');
        try {
            $issued = $this->pairing->redeem(is_string($code) ? $code : '', RequestData::field($request, 'label'));
        } catch (AuthException $exception) {
            if ($exception->errorCode === AuthException::PAIRING_CODE_INVALID) {
                $this->limiter->recordFailure(AttemptLimiter::PAIRING, $ip);
            }
            $status = $exception->errorCode === AuthException::DEVICE_LIMIT_REACHED ? 409 : 422;

            return $this->responder->respond($response, ['code' => $exception->errorCode], $status);
        }
        // Weder Code noch Token ins Log (CLAUDE.md, Kapitel 5).
        $this->logger->info('Gerät gekoppelt', [
            'device_id' => $issued->identity->device->id,
            'role' => $issued->identity->user->role->value,
        ]);
        $device = $issued->identity->device;
        $this->notifier->devicePaired($issued->identity->user, $device, $device->createdAt);

        return $this->cookie->set(
            $this->responder->respond($response, $this->payload->for($issued->identity), 201),
            $issued->token,
        );
    }
}
