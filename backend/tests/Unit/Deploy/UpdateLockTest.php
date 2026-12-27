<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Deploy;

use Gradmesser\Deploy\UpdateLock;
use Gradmesser\Tests\Support\TemporaryDirectory;
use PHPUnit\Framework\TestCase;

final class UpdateLockTest extends TestCase
{
    public function testFollowsTheFile(): void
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
