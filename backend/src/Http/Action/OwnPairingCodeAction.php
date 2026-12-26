<?php

declare(strict_types=1);

namespace Gradmesser\Http\Action;

use Gradmesser\Auth\AuthException;
use Gradmesser\Auth\Identity;
use Gradmesser\Auth\PairingService;
use Gradmesser\Auth\Role;
use Gradmesser\Http\JsonResponder;
use Gradmesser\Http\Payload;
use Gradmesser\Http\RequestData;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * POST, GET und DELETE /pairing/code: Der Vater erzeugt einen Code für ein
 * weiteres eigenes Gerät, fragt dessen Stand ab oder verwirft ihn (SPEC 11).
 *
 * Nur für die Rolle recorder: Ein Code des Admins würde Admin-Geräte koppeln,
 * und die meldet der Admin mit Passwort an.
 */
final class OwnPairingCodeAction
{
    public function __construct(
        private readonly PairingService $pairing,
        private readonly JsonResponder $responder,
    ) {
    }

    public function create(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $identity = RequestData::identity($request);
        if (!self::isRecorder($identity)) {
            return $this->responder->respond($response, ['code' => AuthException::FORBIDDEN], 403);
        }
        try {
            $issued = $this->pairing->createCode($identity->user, $identity->device);
        } catch (AuthException $exception) {
            return $this->responder->respond(
                $response,
                ['code' => $exception->errorCode],
                Payload::errorStatus($exception),
            );
        }

        return $this->responder->respond($response, Payload::issuedCode($issued), 201);
    }

    public function status(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $identity = RequestData::identity($request);
        if (!self::isRecorder($identity)) {
            return $this->responder->respond($response, ['code' => AuthException::FORBIDDEN], 403);
        }

        return $this->responder->respond($response, $this->pairing->status($identity->user)->toArray());
    }

    public function cancel(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $identity = RequestData::identity($request);
        if (!self::isRecorder($identity)) {
            return $this->responder->respond($response, ['code' => AuthException::FORBIDDEN], 403);
        }
        $this->pairing->cancelCode($identity->user);

        return $response->withStatus(204);
    }

    private static function isRecorder(Identity $identity): bool
    {
        return $identity->user->role === Role::Recorder;
    }
}
