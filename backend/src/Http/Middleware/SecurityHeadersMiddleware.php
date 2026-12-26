<?php

declare(strict_types=1);

namespace Gradmesser\Http\Middleware;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Sicherheitsköpfe für jede Antwort der Schnittstelle (SPEC 11).
 *
 * Dieselben Köpfe setzt public/.htaccess für statische Dateien. Hier stehen sie
 * zusätzlich, damit sie auch ohne Apache gelten und testbar sind.
 */
final class SecurityHeadersMiddleware implements MiddlewareInterface
{
    public const HEADERS = [
        'Content-Security-Policy' => "default-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'",
        'Strict-Transport-Security' => 'max-age=31536000',
        'X-Content-Type-Options' => 'nosniff',
        'Referrer-Policy' => 'same-origin',
        'X-Robots-Tag' => 'noindex, nofollow',
        'Cache-Control' => 'no-store',
    ];

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $response = $handler->handle($request);
        foreach (self::HEADERS as $name => $value) {
            $response = $response->withHeader($name, $value);
        }

        return $response;
    }
}
