<?php

declare(strict_types=1);

namespace Gradmesser\Http\Csrf;

/**
 * Ablage in der PHP-Session, wie slim/csrf sie vorsieht.
 *
 * Die Session dient nur dem CSRF-Schutz; angemeldet ist ein Gerät über sein
 * eigenes Cookie. Läuft die Session ab, holt die Oberfläche ein neues Token.
 */
final class SessionCsrfStorage implements CsrfStorage
{
    public const SESSION_NAME = 'gradmesser_session';
    private const KEY = 'csrf';

    public function __construct(private readonly bool $secureCookies)
    {
    }

    public function &tokens(): array
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_name(self::SESSION_NAME);
            session_set_cookie_params([
                'lifetime' => 0,
                'path' => '/',
                'secure' => $this->secureCookies,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
            // Keine von außen vorgegebenen Session-IDs annehmen.
            ini_set('session.use_strict_mode', '1');
            session_start();
        }
        if (!isset($_SESSION[self::KEY]) || !is_array($_SESSION[self::KEY])) {
            $_SESSION[self::KEY] = [];
        }

        return $_SESSION[self::KEY];
    }
}
