<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit;

use Gradmesser\Bootstrap;
use Gradmesser\Build\BuildInfo;
use Gradmesser\Config\Config;
use Gradmesser\Config\ConfigException;
use Gradmesser\ContainerFactory;
use Gradmesser\Mail\Mailer;
use Gradmesser\Mail\SmtpMailer;
use Gradmesser\Mail\UnconfiguredMailer;
use Gradmesser\Scheduling\Scheduler;
use Gradmesser\Push\PushSender;
use Gradmesser\Push\UnconfiguredPushSender;
use Gradmesser\Push\WebPushSender;
use Gradmesser\Tests\Support\MailConfig;
use Gradmesser\Tests\Support\PushKeys;
use Gradmesser\Tests\Support\TestDatabase;
use Gradmesser\Translator;
use Psr\Log\NullLogger;
use Gradmesser\Tests\Support\Sql;
use Gradmesser\Tests\Support\TemporaryDirectory;
use PHPUnit\Framework\TestCase;
use RuntimeException;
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

    public function testCreatesContainerWithSchedulerForCron(): void
    {
        $this->writeProject();

        $container = (new Bootstrap($this->root->path, null))->createContainer();

        self::assertInstanceOf(Scheduler::class, $container->get(Scheduler::class));
        self::assertInstanceOf(Config::class, $container->get(Config::class));
        self::assertInstanceOf(UnconfiguredMailer::class, $container->get(Mailer::class));
        self::assertInstanceOf(Translator::class, $container->get(Translator::class));
    }

    public function testContainerUsesSmtpWhenMailIsConfigured(): void
    {
        $container = ContainerFactory::create(
            Config::fromArray(['log_path' => '/l', 'database_path' => '/d.sqlite'] + MailConfig::VALUES),
            BuildInfo::fromArray(['version' => '1.9.0', 'build_date' => '2027-03-14', 'commit' => 'abc1234']),
            new NullLogger(),
            TestDatabase::create(),
        );

        self::assertInstanceOf(SmtpMailer::class, $container->get(Mailer::class));
        self::assertInstanceOf(UnconfiguredPushSender::class, $container->get(PushSender::class));
    }

    public function testContainerUsesWebPushWhenKeysAreConfigured(): void
    {
        $container = ContainerFactory::create(
            Config::fromArray(['log_path' => '/l', 'database_path' => '/d.sqlite'] + PushKeys::config()),
            BuildInfo::fromArray(['version' => '1.9.0', 'build_date' => '2027-03-14', 'commit' => 'abc1234']),
            new NullLogger(),
            TestDatabase::create(),
        );

        self::assertInstanceOf(WebPushSender::class, $container->get(PushSender::class));
    }

    public function testMissingConfigStopsStartup(): void
    {
        $this->expectException(ConfigException::class);

        (new Bootstrap($this->root->path, null))->createApp();
    }

    public function testOpensDatabaseWithConfiguredJournalMode(): void
    {
        $this->writeProject();
        $this->writeConfig($this->root->path . '/data/gradmesser.sqlite', 'truncate');
        $bootstrap = new Bootstrap($this->root->path, null);

        $pdo = $bootstrap->openDatabase($bootstrap->loadConfig());

        self::assertSame('truncate', Sql::query($pdo, 'PRAGMA journal_mode')->fetchColumn());
        self::assertFileExists($this->root->path . '/data/gradmesser.sqlite');
    }

    public function testDatabaseInWebrootIsRefused(): void
    {
        $this->writeProject();
        $this->writeConfig($this->root->path . '/public/gradmesser.sqlite');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('nicht im Webroot');

        (new Bootstrap($this->root->path, null))->createApp();
    }

    public function testDatabaseInSubfolderOfWebrootIsRefused(): void
    {
        $this->writeProject();
        mkdir($this->root->path . '/public/data');
        $this->writeConfig($this->root->path . '/public/data/gradmesser.sqlite');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('nicht im Webroot');

        (new Bootstrap($this->root->path, null))->loadConfig();
    }

    public function testFolderNamedLikeWebrootIsAllowed(): void
    {
        $this->writeProject();
        mkdir($this->root->path . '/public-data');
        $this->writeConfig($this->root->path . '/public-data/gradmesser.sqlite');

        $config = (new Bootstrap($this->root->path, null))->loadConfig();

        self::assertStringEndsWith('/public-data/gradmesser.sqlite', $config->databasePath());
    }

    public function testMissingDatabaseFolderIsReportedWhenOpening(): void
    {
        $this->writeProject();
        $this->writeConfig($this->root->path . '/fehlt/gradmesser.sqlite');
        $bootstrap = new Bootstrap($this->root->path, null);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Ordner für die Datenbank fehlt');

        $bootstrap->openDatabase($bootstrap->loadConfig());
    }

    public function testLoggerWritesVersionAndLocalTime(): void
    {
        $logDirectory = $this->root->path . '/logs';
        mkdir($logDirectory);
        $logger = Bootstrap::createLogger(
            Config::fromArray(['log_path' => $logDirectory . '/', 'database_path' => '/x.sqlite']),
            BuildInfo::fromArray(['version' => '1.2.3', 'build_date' => '2026-12-26', 'commit' => 'abc1234']),
        );

        $logger->warning('Testmeldung');

        $line = (string) file_get_contents($logDirectory . '/gradmesser.log');
        self::assertStringContainsString('Testmeldung', $line);
        self::assertStringContainsString('"version":"1.2.3"', $line);
        self::assertMatchesRegularExpression('/\+0[12]:00\]/', $line);
    }

    private function writeConfig(string $databasePath, string $journalMode = 'DELETE'): void
    {
        $this->root->write('local/config.php', '<?php return ' . var_export([
            'log_path' => $this->root->path . '/logs',
            'database_path' => $databasePath,
            'database_journal_mode' => $journalMode,
        ], true) . ';');
    }

    private function writeProject(): void
    {
        mkdir($this->root->path . '/logs');
        mkdir($this->root->path . '/data');
        mkdir($this->root->path . '/public');
        $this->writeConfig($this->root->path . '/data/gradmesser.sqlite');
        $this->root->write(
            'build-info.json',
            (string) json_encode(['version' => '0.1.0', 'build_date' => '2026-12-26', 'commit' => 'abc1234'])
        );
    }
}
