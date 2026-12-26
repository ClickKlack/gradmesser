<?php

declare(strict_types=1);

namespace Gradmesser\Http\Action\Admin;

use Gradmesser\Auth\AuthException;
use Gradmesser\Auth\Device;
use Gradmesser\Auth\DeviceManagement;
use Gradmesser\Auth\User;
use Gradmesser\Http\JsonResponder;
use Gradmesser\Http\Payload;
use Gradmesser\Http\RequestData;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;

/**
 * GET /admin/devices und DELETE /admin/devices/{id}: alle Geräte sehen und sperren (SPEC 11).
 */
final class AdminDevicesAction
{
    public function __construct(
        private readonly DeviceManagement $management,
        private readonly JsonResponder $responder,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function list(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $currentId = RequestData::identity($request)->device->id;

        return $this->responder->respond($response, [
            'devices' => array_map(
                /** @param array{device: Device, user: User} $entry */
                static fn (array $entry): array => [
                    ...Payload::device($entry['device'], $currentId),
                    'user' => Payload::user($entry['user']),
                ],
                $this->management->listAll(),
            ),
        ]);
    }

    /**
     * @param array{id: string} $arguments
     */
    public function revoke(
        ServerRequestInterface $request,
        ResponseInterface $response,
        array $arguments,
    ): ResponseInterface {
        $deviceId = RequestData::id($arguments['id']) ?? 0;
        try {
            $this->management->revokeAny(RequestData::identity($request), $deviceId);
        } catch (AuthException $exception) {
            return $this->responder->respond(
                $response,
                ['code' => $exception->errorCode],
                Payload::errorStatus($exception),
            );
        }
        $this->logger->info('Gerät vom Admin gesperrt', ['device_id' => $deviceId]);

        return $response->withStatus(204);
    }
}
