<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Http;

use Gradmesser\Http\RequestData;
use LogicException;
use PHPUnit\Framework\TestCase;
use Slim\Psr7\Factory\ServerRequestFactory;

final class RequestDataTest extends TestCase
{
    public function testFieldFromParsedBody(): void
    {
        $request = (new ServerRequestFactory())->createServerRequest('POST', '/')
            ->withParsedBody(['code' => '12345678']);

        self::assertSame('12345678', RequestData::field($request, 'code'));
        self::assertNull(RequestData::field($request, 'label'));
    }

    public function testFieldWithoutBodyIsNull(): void
    {
        $request = (new ServerRequestFactory())->createServerRequest('POST', '/');

        self::assertNull(RequestData::field($request, 'code'));
    }

    public function testClientIpFallsBackToUnknown(): void
    {
        $request = (new ServerRequestFactory())->createServerRequest('GET', '/');

        self::assertSame('unknown', RequestData::clientIp($request));
        self::assertSame('192.0.2.1', RequestData::clientIp(
            (new ServerRequestFactory())->createServerRequest('GET', '/', ['REMOTE_ADDR' => '192.0.2.1'])
        ));
    }

    public function testIdentityWithoutMiddlewareIsAProgrammingError(): void
    {
        $this->expectException(LogicException::class);

        RequestData::identity((new ServerRequestFactory())->createServerRequest('GET', '/'));
    }
}
