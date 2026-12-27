<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Deploy;

use Gradmesser\Deploy\DeployToken;
use Gradmesser\Deploy\UpdateLock;
use Gradmesser\Tests\Support\SequenceRandomSource;
use Gradmesser\Tests\Support\TemporaryDirectory;
use PHPUnit\Framework\TestCase;

final class DeployTokenTest extends TestCase
{
    public function testGeneratesHexTokenFrom256Bits(): void
    {
        $random = new SequenceRandomSource();

        $token = DeployToken::generate($random);

        self::assertSame(str_repeat('00000001', 8), $token);
    }

    public function testHashMatchesOnlyTheSameToken(): void
    {
        $token = str_repeat('0f', 32);
        $hash = DeployToken::hash($token);

        self::assertSame(hash('sha256', $token), $hash);
        self::assertTrue(DeployToken::matches($token, $hash));
        self::assertFalse(DeployToken::matches(str_repeat('0e', 32), $hash));
    }

    public function testUpdateLockFollowsTheFile(): void
    {
        $directory = new TemporaryDirectory();
        try {
            $lock = UpdateLock::inProject($directory->path);
            self::assertFalse($lock->isActive());

            mkdir($directory->path . '/.deploy');
            touch($directory->path . '/.deploy/updating');

            self::assertTrue($lock->isActive());
        } finally {
            $directory->remove();
        }
    }
}
