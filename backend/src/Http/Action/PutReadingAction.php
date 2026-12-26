<?php

declare(strict_types=1);

namespace Gradmesser\Http\Action;

use Gradmesser\Capture\CaptureException;
use Gradmesser\Capture\SaveReadingService;
use Gradmesser\Http\JsonResponder;
use Gradmesser\Http\RequestData;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;

/**
 * PUT /readings/{date}: Ablesung anlegen oder ändern (SPEC 12).
 */
final class PutReadingAction
{
    public function __construct(
        private readonly SaveReadingService $service,
        private readonly JsonResponder $responder,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * @param array{date: string} $args
     */
    public function __invoke(
        ServerRequestInterface $request,
        ResponseInterface $response,
        array $args,
    ): ResponseInterface {
        $body = $request->getParsedBody();
        $identity = RequestData::identity($request);
        try {
            $result = $this->service->save($args['date'], is_array($body) ? $body : [], $identity);
        } catch (CaptureException $exception) {
            return $this->responder->respond($response, ['code' => $exception->errorCode, ...$exception->details], 422);
        }
        if ($result->status !== 409) {
            $this->logger->info('Ablesung gespeichert', [
                'reading_date' => $args['date'],
                'device_id' => $identity->device->id,
                'status' => $result->status,
            ]);
        }

        return $this->responder->respond($response, $result->body, $result->status);
    }
}
