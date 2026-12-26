<?php

declare(strict_types=1);

namespace Gradmesser\Http\Action;

use Gradmesser\Config\Config;
use Gradmesser\Http\JsonResponder;
use Gradmesser\Scheduling\Scheduler;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * GET /cron?token=…: startet einen Cronlauf, wenn der Hoster nur Aufrufe per URL
 * erlaubt (SPEC 9a). Ohne eingerichtetes Token gibt es den Weg nicht.
 */
final class CronAction
{
    public function __construct(
        private readonly Config $config,
        private readonly Scheduler $scheduler,
        private readonly JsonResponder $responder,
    ) {
    }

    public function __invoke(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $expected = $this->config->cronToken();
        if ($expected === null) {
            return $this->responder->respond($response, ['code' => 'not_found'], 404);
        }
        $token = $request->getQueryParams()['token'] ?? null;
        if (!is_string($token) || !hash_equals($expected, $token)) {
            return $this->responder->respond($response, ['code' => 'forbidden'], 403);
        }

        return $this->responder->respond($response, $this->scheduler->run()->toArray());
    }
}
