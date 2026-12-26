<?php

declare(strict_types=1);

namespace Gradmesser\Http\Action\Admin;

use Gradmesser\Auth\PairingService;
use Gradmesser\Auth\Role;
use Gradmesser\Auth\User;
use Gradmesser\Database\Timestamp;
use Gradmesser\Http\JsonResponder;
use Gradmesser\Repository\UserRepository;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * POST und DELETE /admin/users/{id}/pairing-code: Code für das erste Gerät des
 * Vaters erzeugen oder verwerfen (SPEC 11).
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
        $issued = $this->pairing->createCode($user, null);

        return $this->responder->respond($response, [
            'code' => $issued->code,
            'expires_at' => Timestamp::format($issued->expiresAt),
            // Die Restzeit zählt die Oberfläche ab hier, unabhängig von einer falsch gehenden Geräteuhr.
            'expires_in_seconds' => $issued->expiresAt->getTimestamp() - $issued->issuedAt->getTimestamp(),
        ], 201);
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
        if (preg_match('/^[1-9]\d{0,9}$/', $id) !== 1) {
            return null;
        }
        $user = $this->users->find((int) $id);

        return $user !== null && $user->role === Role::Recorder ? $user : null;
    }
}
