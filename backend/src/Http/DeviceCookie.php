<?php

declare(strict_types=1);

namespace Gradmesser\Http;

use Gradmesser\Config\Config;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Cookie mit dem Token des Geräts: HttpOnly, Secure, SameSite=Lax (SPEC 11).
 */
final class DeviceCookie
{
    public const NAME = 'gradmesser_device';
    /** 400 Tage, so lange gilt die Kopplung; mehr erlauben Browser ohnehin nicht. */
    private const MAX_AGE = 34_560_000;

    public function __construct(private readonly Config $config)
    {
    }

    public function read(ServerRequestInterface $request): ?string
    {
        $value = $request->getCookieParams()[self::NAME] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    public function set(ResponseInterface $response, string $token): ResponseInterface
    {
        return $response->withAddedHeader('Set-Cookie', $this->header($token, self::MAX_AGE));
    }

    public function clear(ResponseInterface $response): ResponseInterface
    {
        return $response->withAddedHeader('Set-Cookie', $this->header('', 0));
    }

    private function header(string $value, int $maxAge): string
    {
        return sprintf(
            '%s=%s; Path=/; Max-Age=%d; HttpOnly; SameSite=Lax%s',
            self::NAME,
            rawurlencode($value),
            $maxAge,
            $this->config->secureCookies() ? '; Secure' : '',
        );
    }
}
