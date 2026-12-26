<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Push;

use Gradmesser\Push\VapidKeys;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class VapidKeysTest extends TestCase
{
    public function testCreatesDifferentKeyPairs(): void
    {
        $first = VapidKeys::create();
        $second = VapidKeys::create();

        self::assertNotSame($first['privateKey'], $second['privateKey']);
        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{87}$/', $first['publicKey']);
    }

    public function testUnexpectedLibraryResultIsAnError(): void
    {
        $this->expectException(RuntimeException::class);

        VapidKeys::create(static fn (): array => ['publicKey' => 'nur einer']);
    }
}
