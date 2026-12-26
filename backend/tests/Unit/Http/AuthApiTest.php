<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Http;

use Gradmesser\Auth\Role;
use Gradmesser\Http\DeviceCookie;
use Gradmesser\Tests\Support\AppHarness;
use Gradmesser\Tests\Support\Sql;
use PHPUnit\Framework\TestCase;

final class AuthApiTest extends TestCase
{
    private const PASSWORD = 'ein-langes-testpasswort';

    private AppHarness $app;

    protected function setUp(): void
    {
        $this->app = new AppHarness();
    }

    public function testProtectedRoutesNeedADevice(): void
    {
        foreach (['/api/v1/session', '/api/v1/admin/users'] as $path) {
            $response = $this->app->request('GET', $path);

            self::assertSame(401, $response->getStatusCode(), $path);
            self::assertSame(['code' => 'unauthenticated'], AppHarness::json($response));
        }
    }

    public function testStatusStaysPublic(): void
    {
        self::assertSame(200, $this->app->request('GET', '/api/v1/status')->getStatusCode());
    }

    public function testCsrfTokenIsRequiredForWrites(): void
    {
        $response = $this->app->request('POST', '/api/v1/pairing', ['code' => '12345678', 'label' => 'Handy'], false);

        self::assertSame(403, $response->getStatusCode());
        self::assertSame(['code' => 'csrf_failed'], AppHarness::json($response));
    }

    public function testEarlierCsrfTokenStaysValid(): void
    {
        $first = AppHarness::json($this->app->request('GET', '/api/v1/csrf'));
        $second = AppHarness::json($this->app->request('GET', '/api/v1/csrf'));

        $body = ['code' => '1', 'label' => 'Handy', ...$first];
        $response = $this->app->request('POST', '/api/v1/pairing', $body, false);

        // Der Wert ist bei jedem Abruf anders maskiert, der Name bleibt.
        self::assertSame($first['csrf_name'], $second['csrf_name']);
        self::assertSame(422, $response->getStatusCode());
    }

    public function testAdminLogsInCreatesCodeAndRecorderPairs(): void
    {
        $recorder = $this->app->createUser('Vater', Role::Recorder);
        $this->app->createUser('Sohn', Role::Admin, self::PASSWORD);

        $login = $this->app->request('POST', '/api/v1/session', ['password' => self::PASSWORD, 'label' => 'Computer']);
        self::assertSame(201, $login->getStatusCode());
        self::assertSame('admin', AppHarness::json($login)['user']['role']);
        $cookie = $login->getHeaderLine('Set-Cookie');
        self::assertStringContainsString('HttpOnly', $cookie);
        self::assertStringContainsString('SameSite=Lax', $cookie);
        self::assertStringContainsString('Secure', $cookie);

        $users = AppHarness::json($this->app->request('GET', '/api/v1/admin/users'));
        self::assertSame([['id' => $recorder->id, 'display_name' => 'Vater']], $users['users']);

        $created = $this->app->request('POST', '/api/v1/admin/users/' . $recorder->id . '/pairing-code');
        self::assertSame(201, $created->getStatusCode());
        $code = AppHarness::json($created);
        self::assertSame('12345678', $code['code']);
        self::assertSame(900, $code['expires_in_seconds']);
        self::assertSame('2027-03-14T15:15:00Z', $code['expires_at']);

        $this->app->forgetCookies();
        $paired = $this->app->request('POST', '/api/v1/pairing', ['code' => '1234 5678', 'label' => 'Handy']);
        self::assertSame(201, $paired->getStatusCode());
        self::assertSame(
            [
                'user' => ['display_name' => 'Vater', 'role' => 'recorder'],
                'device' => ['id' => 2, 'label' => 'Handy'],
                'app' => ['subtitle' => null],
            ],
            AppHarness::json($paired),
        );

        $session = $this->app->request('GET', '/api/v1/session');
        self::assertSame(200, $session->getStatusCode());
        self::assertSame('recorder', AppHarness::json($session)['user']['role']);
    }

    public function testRecorderCannotUseAdminRoutes(): void
    {
        $this->pairRecorder();

        $response = $this->app->request('GET', '/api/v1/admin/users');

        self::assertSame(403, $response->getStatusCode());
        self::assertSame(['code' => 'forbidden'], AppHarness::json($response));
    }

    public function testUsedCodeDoesNotWorkTwice(): void
    {
        $this->pairRecorder();
        $this->app->forgetCookies();

        $response = $this->app->request('POST', '/api/v1/pairing', ['code' => '12345678', 'label' => 'Handy']);

        self::assertSame(422, $response->getStatusCode());
        self::assertSame(['code' => 'pairing_code_invalid'], AppHarness::json($response));
    }

    public function testInvalidLabelIsRejectedWithoutCountingAsFailure(): void
    {
        $this->loginAdminAndCreateCode();
        $this->app->forgetCookies();

        $response = $this->app->request('POST', '/api/v1/pairing', ['code' => '12345678', 'label' => '']);

        self::assertSame(422, $response->getStatusCode());
        self::assertSame(['code' => 'label_invalid'], AppHarness::json($response));
        self::assertSame(0, (int) Sql::query($this->app->pdo, 'SELECT COUNT(*) FROM rate_limits')->fetchColumn());
    }

    public function testDeviceLimitGives409(): void
    {
        $recorder = $this->app->createUser('Vater', Role::Recorder);
        $this->app->createUser('Sohn', Role::Admin, self::PASSWORD);
        for ($i = 0; $i < 5; $i++) {
            $this->app->forgetCookies();
            $this->app->request('POST', '/api/v1/session', ['password' => self::PASSWORD, 'label' => 'Computer']);
            $this->app->request('POST', '/api/v1/admin/users/' . $recorder->id . '/pairing-code');
            $this->app->forgetCookies();
            $this->app->request('POST', '/api/v1/pairing', ['code' => '12345678', 'label' => 'Handy']);
        }
        $this->app->forgetCookies();
        $this->app->request('POST', '/api/v1/session', ['password' => self::PASSWORD, 'label' => 'Computer']);

        $response = $this->app->request('POST', '/api/v1/admin/users/' . $recorder->id . '/pairing-code');

        self::assertSame(409, $response->getStatusCode());
        self::assertSame(['code' => 'device_limit_reached'], AppHarness::json($response));
    }

    public function testWrongCodesAreLimitedPerIp(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->app->request('POST', '/api/v1/pairing', ['code' => '00000000', 'label' => 'Handy']);
        }

        $blocked = $this->app->request('POST', '/api/v1/pairing', ['code' => '00000000', 'label' => 'Handy']);
        $otherIp = $this->app->request(
            'POST',
            '/api/v1/pairing',
            ['code' => '00000000', 'label' => 'Handy'],
            ip: '198.51.100.7',
        );

        self::assertSame(429, $blocked->getStatusCode());
        self::assertSame(['code' => 'too_many_attempts'], AppHarness::json($blocked));
        self::assertSame(422, $otherIp->getStatusCode());
    }

    public function testWrongPasswordGives401AndIsLimited(): void
    {
        $this->app->createUser('Sohn', Role::Admin, self::PASSWORD);

        $first = $this->app->request('POST', '/api/v1/session', ['password' => 'falsch', 'label' => 'Computer']);
        for ($i = 0; $i < 4; $i++) {
            $this->app->request('POST', '/api/v1/session', ['password' => 'falsch', 'label' => 'Computer']);
        }
        $blocked = $this->app->request('POST', '/api/v1/session', ['password' => self::PASSWORD, 'label' => 'PC']);

        self::assertSame(401, $first->getStatusCode());
        self::assertSame(['code' => 'password_invalid'], AppHarness::json($first));
        self::assertSame(429, $blocked->getStatusCode());
    }

    public function testLoginWithInvalidLabelGives422(): void
    {
        $this->app->createUser('Sohn', Role::Admin, self::PASSWORD);

        $response = $this->app->request('POST', '/api/v1/session', ['password' => self::PASSWORD, 'label' => 7]);

        self::assertSame(422, $response->getStatusCode());
        self::assertSame(['code' => 'label_invalid'], AppHarness::json($response));
    }

    public function testLogoutRevokesDevice(): void
    {
        $this->pairRecorder();
        $token = $this->app->cookie(DeviceCookie::NAME);

        $logout = $this->app->request('DELETE', '/api/v1/session');
        self::assertNotNull($token);
        $this->app->setCookie(DeviceCookie::NAME, $token);
        $afterwards = $this->app->request('GET', '/api/v1/session');

        self::assertSame(204, $logout->getStatusCode());
        self::assertStringContainsString('Max-Age=0', $logout->getHeaderLine('Set-Cookie'));
        self::assertSame(401, $afterwards->getStatusCode());
    }

    public function testAuthenticatedResponsesRenewTheCookie(): void
    {
        $this->pairRecorder();

        $response = $this->app->request('GET', '/api/v1/session');

        self::assertStringContainsString(DeviceCookie::NAME . '=', $response->getHeaderLine('Set-Cookie'));
        self::assertStringContainsString('Max-Age=34560000', $response->getHeaderLine('Set-Cookie'));
    }

    public function testCookieWithoutSecureFlagWhenConfigured(): void
    {
        $app = new AppHarness(['secure_cookies' => false]);
        $app->createUser('Sohn', Role::Admin, self::PASSWORD);

        $login = $app->request('POST', '/api/v1/session', ['password' => self::PASSWORD, 'label' => 'Computer']);

        self::assertStringNotContainsString('Secure', $login->getHeaderLine('Set-Cookie'));
    }

    public function testCodesOnlyForRecorders(): void
    {
        $admin = $this->app->createUser('Sohn', Role::Admin, self::PASSWORD);
        $this->app->request('POST', '/api/v1/session', ['password' => self::PASSWORD, 'label' => 'Computer']);

        foreach ([(string) $admin->id, '999', 'abc', '0'] as $id) {
            $created = $this->app->request('POST', '/api/v1/admin/users/' . $id . '/pairing-code');
            $cancelled = $this->app->request('DELETE', '/api/v1/admin/users/' . $id . '/pairing-code');

            self::assertSame(404, $created->getStatusCode(), $id);
            self::assertSame(404, $cancelled->getStatusCode(), $id);
        }
    }

    public function testCancelledCodeNoLongerWorks(): void
    {
        $recorder = $this->loginAdminAndCreateCode();

        $cancel = $this->app->request('DELETE', '/api/v1/admin/users/' . $recorder . '/pairing-code');
        $this->app->forgetCookies();
        $pair = $this->app->request('POST', '/api/v1/pairing', ['code' => '12345678', 'label' => 'Handy']);

        self::assertSame(204, $cancel->getStatusCode());
        self::assertSame(422, $pair->getStatusCode());
    }

    public function testLogsContainNeitherCodeNorToken(): void
    {
        $this->pairRecorder();
        $token = (string) $this->app->cookie(DeviceCookie::NAME);

        $log = json_encode($this->app->logged, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        self::assertStringContainsString('Gerät gekoppelt', $log);
        self::assertStringNotContainsString('12345678', $log);
        self::assertStringNotContainsString($token, $log);
    }

    private function loginAdminAndCreateCode(): int
    {
        $recorder = $this->app->createUser('Vater', Role::Recorder);
        $this->app->createUser('Sohn', Role::Admin, self::PASSWORD);
        $this->app->request('POST', '/api/v1/session', ['password' => self::PASSWORD, 'label' => 'Computer']);
        $this->app->request('POST', '/api/v1/admin/users/' . $recorder->id . '/pairing-code');

        return $recorder->id;
    }

    public function testSessionCarriesConfiguredSubtitle(): void
    {
        $this->app = new AppHarness(['subtitle' => 'Ein Temperaturarchiv']);
        $this->loginAdminAndCreateCode();

        $session = $this->app->request('GET', '/api/v1/session');

        self::assertSame(['subtitle' => 'Ein Temperaturarchiv'], AppHarness::json($session)['app']);
    }

    private function pairRecorder(): void
    {
        $this->loginAdminAndCreateCode();
        $this->app->forgetCookies();
        $response = $this->app->request('POST', '/api/v1/pairing', ['code' => '12345678', 'label' => 'Handy']);
        self::assertSame(201, $response->getStatusCode());
    }
}
