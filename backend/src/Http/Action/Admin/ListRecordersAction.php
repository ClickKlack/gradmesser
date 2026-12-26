<?php

declare(strict_types=1);

namespace Gradmesser\Http\Action\Admin;

use Gradmesser\Auth\Role;
use Gradmesser\Auth\User;
use Gradmesser\Http\JsonResponder;
use Gradmesser\Repository\UserRepository;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * GET /admin/users: Benutzer, für die der Admin einen Code erzeugen kann.
 */
final class ListRecordersAction
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly JsonResponder $responder,
    ) {
    }

    public function __invoke(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        return $this->responder->respond($response, [
            'users' => array_map(
                static fn (User $user): array => ['id' => $user->id, 'display_name' => $user->displayName],
                $this->users->findByRole(Role::Recorder),
            ),
        ]);
    }
}
