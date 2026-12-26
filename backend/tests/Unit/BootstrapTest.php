<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit;

use Gradmesser\Bootstrap;
use Gradmesser\Build\BuildInfo;
use Gradmesser\Config\Config;
use Gradmesser\Config\ConfigException;
use Gradmesser\Tests\Support\TemporaryDirectory;
use PHPUnit\Framework\TestCase;
use Slim\Psr7\Factory\ServerRequestFactory;

final class BootstrapTest extends TestCase
{
    private TemporaryDirectory $root;

    protected function setUp(): void
    {
        $this->root = new TemporaryDirectory();
    }

    protected function tearDown(): void
    {
        $this->root->remove();
    }

    public function testDefaultConfigPathIsLocalFolder(): void
    {
        $expected = $this->root->path . '/local/config.php';

        self::assertSame($expected, (new Bootstrap($this->root->path, null))->configPath());
        self::assertSame($expected, (new Bootstrap($this->root->path, ''))->configPath());
    }

    public function testEnvironmentVariableOverridesConfigPath(): void
    {
        $bootstrap = new Bootstrap($this->root->path, '/elsewhere/config.php');

        self::assertSame('/elsewhere/config.php', $bootstrap->configPath());
    }

    public function testCreatesWorkingAppFromFiles(): void
    {
        $this->writeProject();

        $app = (new Bootstrap($this->root->path, null))->createApp();
        $response = $app->handle((new ServerRequestFactory())->createServerRequest('GET', '/api/v1/status'));

        self::assertSame(200, $response->getStatusCode());
        self::assertStringContainsString('"version":"0.1.0"', (string) $response->getBody());
    }

    public function testMissingConfigStopsStartup(): void
    {
        $this->expectException(ConfigException::class);

        (new Bootstrap($this->root->path, null))->createApp();
    }

    public function testLoggerWritesVersionAndLocalTime(): void
    {
        $logDirectory = $this->root->path . '/logs';
        mkdir($logDirectory);
        $logger = Bootstrap::createLogger(
            Config::fromArray(['log_path' => $logDirectory . '/']),
            BuildInfo::fromArray(['version' => '1.2.3', 'build_date' => '2026-12-26', 'commit' => 'abc1234']),
        );

        $logger->warning('Testmeldung');

        $line = (string) file_get_contents($logDirectory . '/gradmesser.log');
        self::assertStringContainsString('Testmeldung', $line);
        self::assertStringContainsString('"version":"1.2.3"', $line);
        self::assertMatchesRegularExpression('/\+0[12]:00\]/', $line);
    }

    private function writeProject(): void
    {
        mkdir($this->root->path . '/logs');
        $this->root->write(
            'local/config.php',
            "<?php return ['log_path' => " . var_export($this->root->path . '/logs', true) . '];'
        );
        $this->root->write(
            'build-info.json',
            (string) json_encode(['version' => '0.1.0', 'build_date' => '2026-12-26', 'commit' => 'abc1234'])
        );
    }
}
