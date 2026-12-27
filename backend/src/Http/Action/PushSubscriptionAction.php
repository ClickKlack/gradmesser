<?php

declare(strict_types=1);

namespace Gradmesser\Http\Action;

use Gradmesser\Http\JsonResponder;
use Gradmesser\Http\RequestData;
use Gradmesser\Push\PushSubscriptionService;
use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;

/**
 * POST und DELETE /push/subscription: Erinnerung auf diesem Gerät ein- und ausschalten.
 */
final class PushSubscriptionAction
{
    public function __construct(
        private readonly PushSubscriptionService $service,
        private readonly JsonResponder $responder,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function subscribe(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        if (!$this->service->isConfigured()) {
            return $this->responder->respond($response, ['code' => 'push_not_configured'], 409);
        }
        $identity = RequestData::identity($request);
        try {
            $test = $this->service->subscribe(
                $identity,
                RequestData::field($request, 'endpoint'),
                RequestData::field($request, 'keys'),
                RequestData::field($request, 'test') === true,
            );
        } catch (InvalidArgumentException $exception) {
            $status = $exception->getMessage() === 'recorder_only' ? 403 : 422;

            return $this->responder->respond($response, ['code' => $exception->getMessage()], $status);
        }
        // Ohne Adresse und Schlüssel ins Log: Sie würden fremden Versand erlauben.
        $this->logger->info('Erinnerung eingeschaltet', [
            'device_id' => $identity->device->id,
            'test' => $test?->value,
        ]);

        return $this->responder->respond($response, ['subscribed' => true, 'test' => $test?->value], 201);
    }

    public function unsubscribe(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $identity = RequestData::identity($request);
        $this->service->unsubscribe($identity);
        $this->logger->info('Erinnerung ausgeschaltet', ['device_id' => $identity->device->id]);

        return $this->responder->respond($response, ['subscribed' => false]);
    }
}
