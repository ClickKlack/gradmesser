<?php

declare(strict_types=1);

namespace Gradmesser\Http\Csrf;

/**
 * Ablage der CSRF-Tokens. In Betrieb die PHP-Session, in Tests ein Array.
 */
interface CsrfStorage
{
    /**
     * @return array<mixed> Referenz, die slim/csrf direkt verändert
     */
    public function &tokens(): array;
}
