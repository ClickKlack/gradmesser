<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Http;

use Gradmesser\Auth\Role;
use Gradmesser\Tests\Support\AppHarness;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SettingsApiTest extends TestCase
{
    private AppHarness $app;

    protected function setUp(): void
    {
        $this->app = new AppHarness();
        $recorder = $this->app->createUser('Vater', Role::Recorder);
        $this->app->createUser('Sohn', Role::Admin, 'ein-langes-testpasswort');
        $this->app->request('POST', '/api/v1/session', ['password' => 'ein-langes-testpasswort', 'label' => 'PC']);
        $this->app->request('POST', '/api/v1/admin/users/' . $recorder->id . '/pairing-code');
        $this->app->forgetCookies();
        // Der Vater ändert den Richtwert selbst, er gehört zu seinem Alltag.
        $this->app->request('POST', '/api/v1/pairing', ['code' => '12345678', 'label' => 'Handy']);
    }

    public function testDefaultIsFivePm(): void
    {
        self::assertSame(['target_time' => '17:00'], AppHarness::json($this->app->request('GET', '/api/v1/settings')));
    }

    public function testRecorderChangesTargetTimeAndStartScreenUsesIt(): void
    {
        $response = $this->app->request('PUT', '/api/v1/settings/target-time', ['target_time' => '16:30']);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['target_time' => '16:30'], AppHarness::json($response));
        self::assertSame('16:30', AppHarness::json($this->app->request('GET', '/api/v1/settings'))['target_time']);
        self::assertSame('16:30', AppHarness::json($this->app->request('GET', '/api/v1/due'))['target_time']);
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function invalidTimes(): iterable
    {
        yield 'Stunde 24' => ['24:00'];
        yield 'ohne führende Null' => ['7:30'];
        yield 'Zahl' => [1700];
        yield 'fehlt' => [null];
    }

    #[DataProvider('invalidTimes')]
    public function testRejectsInvalidTimes(mixed $time): void
    {
        $response = $this->app->request('PUT', '/api/v1/settings/target-time', ['target_time' => $time]);

        self::assertSame(422, $response->getStatusCode());
        self::assertSame(['code' => 'target_time_invalid'], AppHarness::json($response));
        self::assertSame('17:00', AppHarness::json($this->app->request('GET', '/api/v1/settings'))['target_time']);
    }

    public function testNeedsSignedInDevice(): void
    {
        $this->app->forgetCookies();

        self::assertSame(401, $this->app->request('GET', '/api/v1/settings')->getStatusCode());
        self::assertSame(
            401,
            $this->app->request('PUT', '/api/v1/settings/target-time', ['target_time' => '16:00'])->getStatusCode(),
        );
    }
}
