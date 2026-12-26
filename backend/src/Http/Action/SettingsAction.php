<?php

declare(strict_types=1);

namespace Gradmesser\Http\Action;

use Gradmesser\Http\JsonResponder;
use Gradmesser\Http\RequestData;
use Gradmesser\Settings\TargetTimeSetting;
use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * GET /settings und PUT /settings/target-time: Einstellungen für alle angemeldeten Geräte.
 */
final class SettingsAction
{
    public function __construct(
        private readonly TargetTimeSetting $targetTime,
        private readonly JsonResponder $responder,
    ) {
    }

    public function show(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        return $this->responder->respond($response, ['target_time' => $this->targetTime->get()->toString()]);
    }

    public function updateTargetTime(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $time = RequestData::field($request, 'target_time');
        try {
            $target = $this->targetTime->set(is_string($time) ? $time : '');
        } catch (InvalidArgumentException) {
            return $this->responder->respond($response, ['code' => 'target_time_invalid'], 422);
        }

        return $this->responder->respond($response, ['target_time' => $target->toString()]);
    }
}
