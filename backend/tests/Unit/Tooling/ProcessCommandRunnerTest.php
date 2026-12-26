<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Tooling;

use Gradmesser\Tooling\ProcessCommandRunner;
use PHPUnit\Framework\TestCase;

final class ProcessCommandRunnerTest extends TestCase
{
    public function testCapturesOutputAndExitCode(): void
    {
        $result = (new ProcessCommandRunner(sys_get_temp_dir()))
            ->capture([PHP_BINARY, '-r', 'echo getcwd(); fwrite(STDERR, "ignoriert"); exit(3);']);

        self::assertSame(3, $result->exitCode);
        self::assertFalse($result->succeeded());
        self::assertSame(realpath(sys_get_temp_dir()), realpath($result->output));
    }

    public function testArgumentsAreNotInterpretedByShell(): void
    {
        $result = (new ProcessCommandRunner(sys_get_temp_dir()))
            ->capture([PHP_BINARY, '-r', 'echo $argv[1];', '$(echo unsicher); ls']);

        self::assertTrue($result->succeeded());
        self::assertSame('$(echo unsicher); ls', $result->output);
    }

    public function testStreamReturnsExitCode(): void
    {
        self::assertSame(4, (new ProcessCommandRunner(sys_get_temp_dir()))->stream([PHP_BINARY, '-r', 'exit(4);']));
    }
}
