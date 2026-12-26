<?php

declare(strict_types=1);

namespace Gradmesser\Http\Action;

use Gradmesser\Auth\AuthException;
use Gradmesser\Auth\Device;
use Gradmesser\Auth\DeviceManagement;
use Gradmesser\Http\JsonResponder;
use Gradmesser\Http\Payload;
use Gradmesser\Http\RequestData;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;

/**
 * GET /devices, PATCH und DELETE /devices/{id}: „Meine Geräte“ (SPEC 11).
 */
final class DevicesAction
{
    public function __construct(
        private readonly DeviceManagement $management,
        private readonly JsonResponder $responder,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function list(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $identity = RequestData::identity($request);

        return $this->responder->respond($response, [
            'devices' => array_map(
                static fn (Device $device): array => Payload::device($device, $identity->device->id),
                $this->management->listOwn($identity),
            ),
        ]);
    }

    /**
     * @param array{id: string} $arguments
     */
    public function rename(
        ServerRequestInterface $request,
        ResponseInterface $response,
        array $arguments,
    ): ResponseInterface {
        $identity = RequestData::identity($request);
        try {
            $device = $this->management->rename(
                $identity,
                RequestData::id($arguments['id']) ?? 0,
                RequestData::field($request, 'label'),
            );
        } catch (AuthException $exception) {
            return $this->error($response, $exception);
        }

        return $this->responder->respond($response, Payload::device($device, $identity->device->id));
    }

    /**
     * @param array{id: string} $arguments
     */
    public function remove(
        ServerRequestInterface $request,
        ResponseInterface $response,
        array $arguments,
    ): ResponseInterface {
        $deviceId = RequestData::id($arguments['id']) ?? 0;
        try {
            $this->management->removeOwn(RequestData::identity($request), $deviceId);
        } catch (AuthException $exception) {
            return $this->error($response, $exception);
        }
        $this->logger->info('Gerät entfernt', ['device_id' => $deviceId]);

        return $response->withStatus(204);
    }

    private function error(ResponseInterface $response, AuthException $exception): ResponseInterface
    {
        return $this->responder->respond(
            $response,
            ['code' => $exception->errorCode],
            Payload::errorStatus($exception),
        );
    }
}
