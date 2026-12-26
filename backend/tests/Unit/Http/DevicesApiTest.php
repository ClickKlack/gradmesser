<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Http;

use Gradmesser\Auth\Role;
use Gradmesser\Tests\Support\AppHarness;
use PHPUnit\Framework\TestCase;

final class DevicesApiTest extends TestCase
{
    private const PASSWORD = 'ein-langes-testpasswort';

    private AppHarness $app;
    /** @var array<string, string> */
    private array $admin = [];
    /** @var array<string, string> */
    private array $phone = [];
    private int $recorderId = 0;

    protected function setUp(): void
    {
        $this->app = new AppHarness();
        $this->recorderId = $this->app->createUser('Vater', Role::Recorder)->id;
        $this->app->createUser('Sohn', Role::Admin, self::PASSWORD);
        $this->app->request('POST', '/api/v1/session', ['password' => self::PASSWORD, 'label' => 'PC']);
        $this->admin = $this->app->saveCookies();
        $this->app->request('POST', '/api/v1/admin/users/' . $this->recorderId . '/pairing-code');
        $this->app->forgetCookies();
        $this->app->request('POST', '/api/v1/pairing', ['code' => '12345678', 'label' => 'Handy']);
        $this->phone = $this->app->saveCookies();
    }

    public function testRecorderAddsAnotherDeviceAndSeesIt(): void
    {
        $created = $this->app->request('POST', '/api/v1/pairing/code');
        self::assertSame(201, $created->getStatusCode());
        $code = AppHarness::json($created);
        self::assertSame(900, $code['expires_in_seconds']);
        self::assertSame('pending', AppHarness::json($this->app->request('GET', '/api/v1/pairing/code'))['state']);

        $this->app->forgetCookies();
        $this->app->request('POST', '/api/v1/pairing', ['code' => $code['code'], 'label' => 'Computer']);
        $this->app->restoreCookies($this->phone);

        self::assertSame(
            ['state' => 'used', 'id' => $code['id'], 'device_label' => 'Computer'],
            AppHarness::json($this->app->request('GET', '/api/v1/pairing/code')),
        );
    }

    public function testRecorderCancelsOwnCode(): void
    {
        $this->app->request('POST', '/api/v1/pairing/code');

        $cancel = $this->app->request('DELETE', '/api/v1/pairing/code');

        self::assertSame(204, $cancel->getStatusCode());
        self::assertSame('cancelled', AppHarness::json($this->app->request('GET', '/api/v1/pairing/code'))['state']);
    }

    public function testAdminCannotUseOwnCodeRoutes(): void
    {
        $this->app->restoreCookies($this->admin);

        foreach (['POST', 'GET', 'DELETE'] as $method) {
            $response = $this->app->request($method, '/api/v1/pairing/code');

            self::assertSame(403, $response->getStatusCode(), $method);
            self::assertSame(['code' => 'forbidden'], AppHarness::json($response));
        }
    }

    public function testAdminSeesStatusOfRecorderCode(): void
    {
        $this->app->restoreCookies($this->admin);

        $status = $this->app->request('GET', '/api/v1/admin/users/' . $this->recorderId . '/pairing-code');
        $unknown = $this->app->request('GET', '/api/v1/admin/users/999/pairing-code');

        self::assertSame(['state' => 'used', 'id' => 1, 'device_label' => 'Handy'], AppHarness::json($status));
        self::assertSame(404, $unknown->getStatusCode());
    }

    public function testFiveDevicesBlockANewCode(): void
    {
        for ($i = 0; $i < 4; $i++) {
            $code = AppHarness::json($this->app->request('POST', '/api/v1/pairing/code'));
            $this->app->forgetCookies();
            $this->app->request('POST', '/api/v1/pairing', ['code' => $code['code'], 'label' => 'Gerät ' . $i]);
            $this->app->restoreCookies($this->phone);
        }

        $response = $this->app->request('POST', '/api/v1/pairing/code');

        self::assertSame(409, $response->getStatusCode());
        self::assertSame(['code' => 'device_limit_reached'], AppHarness::json($response));
    }

    public function testListsOwnDevicesWithCurrentMarked(): void
    {
        $this->clock()->advance('+2 hours');
        $this->app->request('GET', '/api/v1/session');

        $devices = AppHarness::json($this->app->request('GET', '/api/v1/devices'))['devices'];

        self::assertSame([[
            'id' => 2,
            'label' => 'Handy',
            'created_at' => '2027-03-14T15:00:00Z',
            'last_used_at' => '2027-03-14T17:00:00Z',
            'current' => true,
        ]], $devices);
    }

    public function testRenamesAndRemovesDevices(): void
    {
        $code = AppHarness::json($this->app->request('POST', '/api/v1/pairing/code'));
        $this->app->forgetCookies();
        $this->app->request('POST', '/api/v1/pairing', ['code' => $code['code'], 'label' => 'Computer']);
        $this->app->restoreCookies($this->phone);

        $renamed = $this->app->request('PATCH', '/api/v1/devices/3', ['label' => 'Laptop']);
        self::assertSame(200, $renamed->getStatusCode());
        self::assertSame('Laptop', AppHarness::json($renamed)['label']);
        self::assertFalse(AppHarness::json($renamed)['current']);

        self::assertSame(409, $this->app->request('DELETE', '/api/v1/devices/2')->getStatusCode());
        self::assertSame(204, $this->app->request('DELETE', '/api/v1/devices/3')->getStatusCode());
        self::assertCount(1, AppHarness::json($this->app->request('GET', '/api/v1/devices'))['devices']);
    }

    public function testInvalidRequestsGiveCodes(): void
    {
        $invalidLabel = $this->app->request('PATCH', '/api/v1/devices/2', ['label' => '']);
        $foreign = $this->app->request('PATCH', '/api/v1/devices/1', ['label' => 'Neu']);
        $nonsense = $this->app->request('DELETE', '/api/v1/devices/abc');

        self::assertSame(422, $invalidLabel->getStatusCode());
        self::assertSame(['code' => 'label_invalid'], AppHarness::json($invalidLabel));
        self::assertSame(404, $foreign->getStatusCode());
        self::assertSame(404, $nonsense->getStatusCode());
    }

    public function testAdminListsAndRevokesDevices(): void
    {
        $this->app->restoreCookies($this->admin);

        $devices = AppHarness::json($this->app->request('GET', '/api/v1/admin/devices'))['devices'];
        self::assertCount(2, $devices);
        self::assertSame(['display_name' => 'Vater', 'role' => 'recorder'], $devices[0]['user']);

        self::assertSame(409, $this->app->request('DELETE', '/api/v1/admin/devices/1')->getStatusCode());
        self::assertSame(404, $this->app->request('DELETE', '/api/v1/admin/devices/999')->getStatusCode());
        self::assertSame(204, $this->app->request('DELETE', '/api/v1/admin/devices/2')->getStatusCode());

        $this->app->restoreCookies($this->phone);
        self::assertSame(401, $this->app->request('GET', '/api/v1/session')->getStatusCode());
    }

    public function testRecorderCannotSeeAllDevices(): void
    {
        self::assertSame(403, $this->app->request('GET', '/api/v1/admin/devices')->getStatusCode());
    }

    private function clock(): \Gradmesser\Tests\Support\FixedClock
    {
        return $this->app->clock;
    }
}
