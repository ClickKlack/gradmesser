<?php

declare(strict_types=1);

namespace Gradmesser\Http\Action;

use Gradmesser\Build\BuildInfo;
use Gradmesser\Http\JsonResponder;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Stand der Anwendung.
 *
 * Liefert vorerst nur die Version. Das Deployskript vergleicht sie nach dem
 * Hochladen. Fällige Stichtage kommen mit der Erfassung dazu (SPEC 12).
 */
final class StatusAction
{
    public function __construct(
        private readonly BuildInfo $buildInfo,
        private readonly JsonResponder $responder,
    ) {
    }

    public function __invoke(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        return $this->responder->respond($response, $this->buildInfo->toArray());
    }
}
