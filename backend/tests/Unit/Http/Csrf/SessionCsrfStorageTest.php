<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Http\Csrf;

use Gradmesser\Http\Csrf\SessionCsrfStorage;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

/**
 * Eigener Prozess, weil eine PHP-Session nur einmal je Prozess startet und
 * Kopfzeilen braucht, die vorher nicht gesendet sein dürfen.
 */
final class SessionCsrfStorageTest extends TestCase
{
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testStartsSessionWithSafeCookie(): void
    {
        $storage = new SessionCsrfStorage(true);

        $tokens = &$storage->tokens();
        $tokens['name'] = 'wert';

        self::assertSame(PHP_SESSION_ACTIVE, session_status());
        self::assertSame(SessionCsrfStorage::SESSION_NAME, session_name());
        $params = session_get_cookie_params();
        self::assertTrue($params['secure']);
        self::assertTrue($params['httponly']);
        self::assertSame('Lax', $params['samesite']);
        self::assertSame(['csrf' => ['name' => 'wert']], $_SESSION);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testReusesRunningSessionAndRepairsForeignValue(): void
    {
        $first = new SessionCsrfStorage(false);
        $first->tokens();
        $_SESSION['csrf'] = 'kaputt';

        $tokens = &(new SessionCsrfStorage(false))->tokens();

        self::assertSame([], $tokens);
        self::assertFalse(session_get_cookie_params()['secure']);
    }
}
