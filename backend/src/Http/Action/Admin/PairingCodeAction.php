<?php

declare(strict_types=1);

namespace Gradmesser\Http\Action\Admin;

use Gradmesser\Auth\AuthException;
use Gradmesser\Auth\PairingService;
use Gradmesser\Auth\Role;
use Gradmesser\Auth\User;
use Gradmesser\Http\JsonResponder;
use Gradmesser\Http\Payload;
use Gradmesser\Http\RequestData;
use Gradmesser\Repository\UserRepository;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * POST, GET und DELETE /admin/users/{id}/pairing-code: Code für das erste Gerät
 * des Vaters erzeugen, seinen Stand abfragen oder ihn verwerfen (SPEC 11).
 */
final class PairingCodeAction
{
    public function __construct(
        private readonly PairingService $pairing,
        private readonly UserRepository $users,
        private readonly JsonResponder $responder,
    ) {
    }

    /**
     * @param array{id: string} $arguments
     */
    public function create(
        ServerRequestInterface $request,
        ResponseInterface $response,
        array $arguments,
    ): ResponseInterface {
        $user = $this->recorder($arguments['id']);
        if ($user === null) {
            return $this->responder->respond($response, ['code' => 'not_found'], 404);
        }
        try {
            $issued = $this->pairing->createCode($user, null);
        } catch (AuthException $exception) {
            return $this->responder->respond(
                $response,
                ['code' => $exception->errorCode],
                Payload::errorStatus($exception),
            );
        }

        return $this->responder->respond($response, Payload::issuedCode($issued), 201);
    }

    /**
     * @param array{id: string} $arguments
     */
    public function status(
        ServerRequestInterface $request,
        ResponseInterface $response,
        array $arguments,
    ): ResponseInterface {
        $user = $this->recorder($arguments['id']);
        if ($user === null) {
            return $this->responder->respond($response, ['code' => 'not_found'], 404);
        }

        return $this->responder->respond($response, $this->pairing->status($user)->toArray());
    }

    /**
     * @param array{id: string} $arguments
     */
    public function cancel(
        ServerRequestInterface $request,
        ResponseInterface $response,
        array $arguments,
    ): ResponseInterface {
        $user = $this->recorder($arguments['id']);
        if ($user === null) {
            return $this->responder->respond($response, ['code' => 'not_found'], 404);
        }
        $this->pairing->cancelCode($user);

        return $response->withStatus(204);
    }

    /**
     * Codes gibt es über diesen Weg nur für Benutzer mit Rolle recorder.
     */
    private function recorder(string $id): ?User
    {
        $userId = RequestData::id($id);
        $user = $userId === null ? null : $this->users->find($userId);

        return $user !== null && $user->role === Role::Recorder ? $user : null;
    }
}
