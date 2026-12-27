<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Http;

use Gradmesser\Auth\Role;
use Gradmesser\Tests\Support\AppHarness;
use Gradmesser\Tests\Support\TemporaryDirectory;
use PHPUnit\Framework\TestCase;

final class SchedulingApiTest extends TestCase
{
    private const PASSWORD = 'ein-langes-testpasswort';

    private TemporaryDirectory $directory;

    protected function setUp(): void
    {
        $this->directory = new TemporaryDirectory();
    }

    protected function tearDown(): void
    {
        $this->directory->remove();
    }

    /**
     * @param array<string, mixed> $config
     */
    private function app(array $config = [], string $now = '2027-01-10T02:30:00Z'): AppHarness
    {
        return new AppHarness($config + ['backup_path' => $this->directory->path], $now);
    }

    private static function signInAdmin(AppHarness $app): void
    {
        $app->createUser('admin', Role::Admin, self::PASSWORD);
        $app->request('POST', '/api/v1/session', ['password' => self::PASSWORD, 'label' => 'PC']);
    }

    public function testCronUrlIsUnavailableWithoutToken(): void
    {
        $response = $this->app()->request('GET', '/api/v1/cron?token=irgendwas');

        self::assertSame(404, $response->getStatusCode());
    }

    public function testCronUrlRejectsWrongOrMissingToken(): void
    {
        $app = $this->app(['cron_token' => 'richtig']);

        self::assertSame(403, $app->request('GET', '/api/v1/cron?token=falsch')->getStatusCode());
        self::assertSame(403, $app->request('GET', '/api/v1/cron')->getStatusCode());
        self::assertSame(403, $app->request('GET', '/api/v1/cron?token[]=richtig')->getStatusCode());
    }

    public function testCronUrlRunsDueTasks(): void
    {
        $app = $this->app(['cron_token' => 'richtig']);

        $response = $app->request('GET', '/api/v1/cron?token=richtig');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(
            ['skipped' => false, 'ran' => ['backup', 'cleanup'], 'failed' => []],
            AppHarness::json($response),
        );
        self::assertFileExists($this->directory->path . '/gradmesser-2027-01-10.sqlite');
    }

    public function testTasksNeedAdmin(): void
    {
        $app = $this->app();
        $app->createUser('recorder', Role::Recorder);

        self::assertSame(401, $app->request('GET', '/api/v1/admin/tasks')->getStatusCode());
    }

    public function testTasksWarnWhenCronNeverRan(): void
    {
        $app = $this->app();
        self::signInAdmin($app);

        $body = AppHarness::json($app->request('GET', '/api/v1/admin/tasks'));

        self::assertSame(['cron' => ['last_run_at' => null, 'stale' => true], 'tasks' => []], $body);
    }

    public function testTasksShowStateAfterRun(): void
    {
        $app = $this->app(['cron_token' => 'richtig', 'backup_path' => $this->directory->path . '/fehlt']);
        $app->request('GET', '/api/v1/cron?token=richtig');
        self::signInAdmin($app);

        $body = AppHarness::json($app->request('GET', '/api/v1/admin/tasks'));

        self::assertSame(['last_run_at' => '2027-01-10T02:30:00Z', 'stale' => false], $body['cron']);
        self::assertIsArray($body['tasks']);
        [$backup, $cleanup] = $body['tasks'];
        self::assertIsArray($backup);
        self::assertSame('backup', $backup['name']);
        self::assertNull($backup['last_success_at']);
        self::assertSame('2027-01-10T02:30:00Z', $backup['last_failure_at']);
        self::assertIsString($backup['last_error']);
        self::assertStringContainsString('Ordner für Sicherungen', $backup['last_error']);
        self::assertSame(['name' => 'cleanup', 'last_started_at' => '2027-01-10T02:30:00Z',
            'last_success_at' => '2027-01-10T02:30:00Z', 'last_failure_at' => null, 'last_error' => null], $cleanup);
    }

    public function testCronIsStaleAfterTwoHours(): void
    {
        $app = $this->app(['cron_token' => 'richtig']);
        $app->request('GET', '/api/v1/cron?token=richtig');
        self::signInAdmin($app);

        $app->clock->advance('+2 hours');
        $fresh = AppHarness::json($app->request('GET', '/api/v1/admin/tasks'));
        $app->clock->advance('+1 second');
        $stale = AppHarness::json($app->request('GET', '/api/v1/admin/tasks'));

        self::assertSame(false, self::cron($fresh)['stale']);
        self::assertSame(true, self::cron($stale)['stale']);
    }

    /**
     * @param array<mixed> $body
     * @return array<mixed>
     */
    private static function cron(array $body): array
    {
        self::assertIsArray($body['cron']);

        return $body['cron'];
    }
}
