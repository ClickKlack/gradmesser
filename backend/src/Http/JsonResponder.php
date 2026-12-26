<?php

declare(strict_types=1);

namespace Gradmesser\Http;

use Psr\Http\Message\ResponseInterface;

/**
 * Schreibt Antworten der Schnittstelle einheitlich als UTF-8-JSON.
 */
final class JsonResponder
{
    /**
     * @param array<mixed> $data
     */
    public function respond(ResponseInterface $response, array $data, int $status = 200): ResponseInterface
    {
        $response->getBody()->write(
            json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        );

        return $response
            ->withStatus($status)
            ->withHeader('Content-Type', 'application/json; charset=utf-8');
    }
}
