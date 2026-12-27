<?php

declare(strict_types=1);

namespace Gradmesser\Http\Middleware;

use Gradmesser\Config\Config;
use Gradmesser\Deploy\DeployToken;
use Gradmesser\Http\JsonResponder;
use Gradmesser\Http\RequestData;
use Gradmesser\Security\AttemptLimiter;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;

/**
 * Nur das Deployskript mit dem Schlüssel aus local/deploy.env (SPEC 13.7):
 * „Authorization: Bearer …“. Ohne eingerichteten Hash gibt es den Weg nicht,
 * falsche Schlüssel werden wie Passwörter begrenzt.
 */
final class DeployTokenMiddleware implements MiddlewareInterface
{
    public function __construct(
        private readonly Config $config,
        private readonly AttemptLimiter $limiter,
        private readonly ResponseFactoryInterface $responseFactory,
        private readonly JsonResponder $json,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $expected = $this->config->deployTokenHash();
        if ($expected === null) {
            return $this->deny(['code' => 'not_found'], 404);
        }
        $ip = RequestData::clientIp($request);
        if ($this->limiter->isBlocked(AttemptLimiter::DEPLOY, $ip)) {
            return $this->deny(['code' => 'too_many_attempts'], 429);
        }
        $token = self::bearer($request->getHeaderLine('Authorization'));
        if ($token === null || !DeployToken::matches($token, $expected)) {
            $this->limiter->recordFailure(AttemptLimiter::DEPLOY, $ip);
            // Ohne den Schlüssel selbst: Logs enthalten keine Zugangsdaten (CLAUDE.md, Kapitel 5).
            $this->logger->warning('Deploy-Aufruf mit falschem oder fehlendem Schlüssel abgelehnt.');

            return $this->deny(['code' => 'forbidden'], 403);
        }

        return $handler->handle($request);
    }

    private static function bearer(string $header): ?string
    {
        return preg_match('/^Bearer ([0-9a-f]{64})$/', $header, $match) === 1 ? $match[1] : null;
    }

    /**
     * @param array<string, string> $body
     */
    private function deny(array $body, int $status): ResponseInterface
    {
        return $this->json->respond($this->responseFactory->createResponse(), $body, $status);
    }
}
