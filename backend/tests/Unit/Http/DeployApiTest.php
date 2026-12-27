<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Http;

use DI\Container;
use Gradmesser\Clock\Clock;
use Gradmesser\Database\Migrator;
use Gradmesser\Deploy\DeployToken;
use Gradmesser\Tests\Support\AppHarness;
use Gradmesser\Tests\Support\TemporaryDirectory;
use PDO;
use PHPUnit\Framework\TestCase;

final class DeployApiTest extends TestCase
{
    private const TOKEN = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    private ?TemporaryDirectory $backups = null;

    protected function tearDown(): void
    {
        $this->backups?->remove();
    }

    /**
     * @param array<string, mixed> $config
     */
    private static function app(array $config = []): AppHarness
    {
        return new AppHarness(['deploy_token_hash' => DeployToken::hash(self::TOKEN), ...$config]);
    }

    /**
     * @return array<string, string>
     */
    private static function auth(string $token = self::TOKEN): array
    {
        return ['Authorization' => 'Bearer ' . $token];
    }

    public function testStateNamesVersionLockAndPendingMigrations(): void
    {
        $app = self::app();

        $response = $app->request('GET', '/api/v1/deploy/state', headers: self::auth());

        self::assertSame(200, $response->getStatusCode());
        self::assertSame([
            'version' => '1.9.0',
            'build_date' => '2027-03-14',
            'commit' => 'abc1234',
            'updating' => false,
            'pending_migrations' => [],
        ], AppHarness::json($response));
    }

    public function testStateWorksWhileUpdatingAndAppApiDoesNot(): void
    {
        $app = self::app();
        $app->setUpdating(true);
        try {
            $state = $app->request('GET', '/api/v1/deploy/state', headers: self::auth());
            $due = $app->request('GET', '/api/v1/due');
            $csrf = $app->request('GET', '/api/v1/csrf');
            $status = $app->request('GET', '/api/v1/status');

            self::assertTrue(AppHarness::json($state)['updating']);
            self::assertSame(503, $due->getStatusCode());
            self::assertSame(['code' => 'updating'], AppHarness::json($due));
            self::assertSame('60', $due->getHeaderLine('Retry-After'));
            self::assertSame(503, $csrf->getStatusCode());
            self::assertSame(200, $status->getStatusCode());
            self::assertTrue(AppHarness::json($status)['updating']);
        } finally {
            $app->setUpdating(false);
        }
        self::assertSame(200, $app->request('GET', '/api/v1/csrf')->getStatusCode());
        self::assertFalse(AppHarness::json($app->request('GET', '/api/v1/status'))['updating']);
    }

    public function testCronPausesWhileUpdating(): void
    {
        $app = self::app(['cron_token' => 'cron-geheim']);
        $app->setUpdating(true);
        try {
            $response = $app->request('GET', '/api/v1/cron?token=cron-geheim');

            self::assertSame(503, $response->getStatusCode());
        } finally {
            $app->setUpdating(false);
        }
    }

    public function testBackupWritesDeployCopy(): void
    {
        $this->backups = new TemporaryDirectory();
        $app = self::app(['backup_path' => $this->backups->path]);

        $response = $app->request('POST', '/api/v1/deploy/backup', withCsrf: false, headers: self::auth());

        // 15:00 UTC ist 16:00 in Berlin.
        self::assertSame(['file' => 'gradmesser-deploy-2027-03-14-160000.sqlite'], AppHarness::json($response));
        self::assertFileExists($this->backups->path . '/gradmesser-deploy-2027-03-14-160000.sqlite');
    }

    public function testBackupNeedsPathAndReportsFailure(): void
    {
        $missing = self::app()->request('POST', '/api/v1/deploy/backup', withCsrf: false, headers: self::auth());
        self::assertSame(409, $missing->getStatusCode());
        self::assertSame(['code' => 'backup_path_missing'], AppHarness::json($missing));

        $app = self::app(['backup_path' => '/gibt/es/nicht']);
        $failed = $app->request('POST', '/api/v1/deploy/backup', withCsrf: false, headers: self::auth());
        self::assertSame(500, $failed->getStatusCode());
        self::assertSame(['code' => 'backup_failed'], AppHarness::json($failed));
        self::assertStringContainsString('Sicherung vor dem Deployment fehlgeschlagen', $app->logged[0]['message']);
    }

    public function testMigrateRunsPendingMigrations(): void
    {
        // Echte Migrationen plus eine neue, wie sie mit einem Deployment käme.
        $this->backups = new TemporaryDirectory();
        foreach (glob(dirname(__DIR__, 3) . '/migrations/*.sql') ?: [] as $file) {
            copy($file, $this->backups->path . '/' . basename($file));
        }
        $this->backups->write('0099_deploy_test.sql', 'CREATE TABLE deploy_test (id INTEGER PRIMARY KEY);');
        $directory = $this->backups->path;
        $app = new AppHarness(
            ['deploy_token_hash' => DeployToken::hash(self::TOKEN)],
            overrides: [Migrator::class => static fn (Container $c): Migrator => new Migrator(
                $c->get(PDO::class),
                $directory,
                $c->get(Clock::class),
            )],
        );
        $state = $app->request('GET', '/api/v1/deploy/state', headers: self::auth());
        self::assertSame(['0099_deploy_test'], AppHarness::json($state)['pending_migrations']);

        $response = $app->request('POST', '/api/v1/deploy/migrate', withCsrf: false, headers: self::auth());

        self::assertSame(['applied' => ['0099_deploy_test']], AppHarness::json($response));
        $again = $app->request('POST', '/api/v1/deploy/migrate', withCsrf: false, headers: self::auth());
        self::assertSame(['applied' => []], AppHarness::json($again));
    }

    public function testMigrateReportsFailureWithoutDetails(): void
    {
        $app = self::app();
        $app->pdo->exec("UPDATE schema_migrations SET checksum = 'falsch' WHERE version = 1");

        $response = $app->request('POST', '/api/v1/deploy/migrate', withCsrf: false, headers: self::auth());

        self::assertSame(500, $response->getStatusCode());
        self::assertSame(['code' => 'migration_failed'], AppHarness::json($response));
        self::assertStringContainsString('Migration beim Deployment fehlgeschlagen', $app->logged[0]['message']);
    }

    public function testWithoutConfiguredHashTheRoutesDoNotExist(): void
    {
        $response = (new AppHarness())->request('GET', '/api/v1/deploy/state', headers: self::auth());

        self::assertSame(404, $response->getStatusCode());
    }

    public function testRejectsWrongOrMissingTokenAndLimitsAttempts(): void
    {
        $app = self::app();

        $wrong = $app->request('GET', '/api/v1/deploy/state', headers: self::auth(str_repeat('b', 64)));
        $missing = $app->request('GET', '/api/v1/deploy/state');
        $malformed = $app->request('GET', '/api/v1/deploy/state', headers: ['Authorization' => self::TOKEN]);

        self::assertSame(403, $wrong->getStatusCode());
        self::assertSame(403, $missing->getStatusCode());
        self::assertSame(403, $malformed->getStatusCode());
        foreach ($app->logged as $entry) {
            self::assertStringNotContainsString(self::TOKEN, $entry['message']);
        }
        $app->request('GET', '/api/v1/deploy/state');
        $app->request('GET', '/api/v1/deploy/state');
        $blocked = $app->request('GET', '/api/v1/deploy/state', headers: self::auth());
        self::assertSame(429, $blocked->getStatusCode());
    }
}
