<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Tooling;

use Gradmesser\Tooling\DevServerPlan;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DevServerPlanTest extends TestCase
{
    public function testDefaultsUseLocalConfigAndStandardPorts(): void
    {
        $plan = self::plan([]);

        self::assertSame(['php', '-S', '127.0.0.1:8080', '-t', 'public', 'public/index.php'], $plan->apiCommand);
        self::assertSame(['node_modules/.bin/vite', '--port', '5173', '--strictPort'], $plan->webCommand);
        self::assertSame(
            ['GRADMESSER_CONFIG' => '/project/local/config.php', 'GRADMESSER_API_PORT' => '8080'],
            $plan->environment
        );
        self::assertSame([8080, 5173], [$plan->apiPort, $plan->webPort]);
        self::assertFalse($plan->lan);
    }

    public function testLanMakesOnlyTheWebServerReachableInNetwork(): void
    {
        $plan = self::plan(['--lan', '--web-port=3000']);

        self::assertTrue($plan->lan);
        self::assertSame(
            ['node_modules/.bin/vite', '--port', '3000', '--strictPort', '--host', '0.0.0.0'],
            $plan->webCommand
        );
        self::assertSame('127.0.0.1:8080', $plan->apiCommand[2]);
    }

    public function testPortsCanBeChanged(): void
    {
        $plan = self::plan(['--web-port=3000', '--api-port=9000']);

        self::assertSame('127.0.0.1:9000', $plan->apiCommand[2]);
        self::assertSame(['node_modules/.bin/vite', '--port', '3000', '--strictPort'], $plan->webCommand);
        self::assertSame('9000', $plan->environment['GRADMESSER_API_PORT']);
    }

    public function testEnvironmentVariableOverridesConfigPath(): void
    {
        $plan = self::plan([], '/elsewhere/config.php');

        self::assertSame('/elsewhere/config.php', $plan->environment['GRADMESSER_CONFIG']);
    }

    public function testEmptyEnvironmentVariableFallsBackToLocalConfig(): void
    {
        self::assertSame('/project/local/config.php', self::plan([], '')->environment['GRADMESSER_CONFIG']);
    }

    public function testMissingConfigNamesTemplate(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('cp config.example.php local/config.php');

        DevServerPlan::create('/project', [], null, 'php', static fn (string $path): bool => false);
    }

    public function testOnlyTheChosenConfigIsChecked(): void
    {
        $checked = [];
        $recordCheck = static function (string $path) use (&$checked): bool {
            $checked[] = $path;

            return true;
        };

        DevServerPlan::create('/project', [], '/elsewhere/config.php', 'php', $recordCheck);

        self::assertSame(['/elsewhere/config.php'], $checked);
    }

    public function testSamePortTwiceIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('verschiedene Ports');

        self::plan(['--api-port=5173']);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidArguments(): iterable
    {
        yield 'unbekannte Option' => ['--port=8080', 'Unbekannte Option'];
        yield 'ohne Wert' => ['--api-port', 'Unbekannte Option'];
        yield 'lan mit Wert' => ['--lan=1', 'Unbekannte Option'];
        yield 'Text' => ['--api-port=abc', 'Ungültiger Port'];
        yield 'leer' => ['--web-port=', 'Ungültiger Port'];
        yield 'zu klein' => ['--api-port=80', 'Ungültiger Port'];
        yield 'Grenze unten' => ['--api-port=1023', 'Ungültiger Port'];
        yield 'zu groß' => ['--web-port=65536', 'Ungültiger Port'];
        yield 'Kommazahl' => ['--web-port=5173.5', 'Ungültiger Port'];
    }

    #[DataProvider('invalidArguments')]
    public function testInvalidArgumentsAreRejected(string $argument, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        self::plan([$argument]);
    }

    public function testPortLimitsAreAccepted(): void
    {
        $plan = self::plan(['--api-port=1024', '--web-port=65535']);

        self::assertSame([1024, 65535], [$plan->apiPort, $plan->webPort]);
    }

    /**
     * @param list<string> $arguments
     */
    private static function plan(array $arguments, ?string $configPath = null): DevServerPlan
    {
        $exists = static fn (string $path): bool => true;

        return DevServerPlan::create('/project', $arguments, $configPath, 'php', $exists);
    }
}
