<?php

declare(strict_types=1);

namespace Gradmesser\Http\Action;

use Gradmesser\Build\BuildInfo;
use Gradmesser\Config\Config;
use Gradmesser\Deploy\UpdateLock;
use Gradmesser\Http\JsonResponder;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Stand der Anwendung.
 *
 * Liefert vorerst Version und Repository-Adresse. Das Deployskript vergleicht
 * die Version nach dem Hochladen, die Über-Seite verweist mit der Adresse auf
 * den Quellcode. Fällige Stichtage kommen mit der Erfassung dazu (SPEC 12).
 */
final class StatusAction
{
    public function __construct(
        private readonly BuildInfo $buildInfo,
        private readonly Config $config,
        private readonly UpdateLock $lock,
        private readonly JsonResponder $responder,
    ) {
    }

    public function __invoke(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        return $this->responder->respond(
            $response,
            [
                ...$this->buildInfo->toArray(),
                'repository_url' => $this->config->repositoryUrl(),
                'updating' => $this->lock->isActive(),
            ]
        );
    }
}
