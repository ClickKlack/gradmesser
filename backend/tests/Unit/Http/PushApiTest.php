<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Http;

use Gradmesser\Auth\Role;
use Gradmesser\Push\PushMessage;
use Gradmesser\Push\PushOutcome;
use Gradmesser\Push\PushResult;
use Gradmesser\Push\PushSubscriptionService;
use Gradmesser\Tests\Support\AppHarness;
use Gradmesser\Tests\Support\PushKeys;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PushApiTest extends TestCase
{
    private const PASSWORD = 'ein-langes-testpasswort';
    private const ENDPOINT = 'https://push.example.org/send/abc';

    /**
     * Gekoppeltes Gerät des Ablesers; die Cookies des Admins sind danach vergessen.
     */
    private static function recorderApp(bool $configured = true): AppHarness
    {
        $app = new AppHarness($configured ? PushKeys::config() : []);
        $recorder = $app->createUser('recorder', Role::Recorder);
        $app->createUser('admin', Role::Admin, self::PASSWORD);
        $app->request('POST', '/api/v1/session', ['password' => self::PASSWORD, 'label' => 'PC']);
        $app->request('POST', '/api/v1/admin/users/' . $recorder->id . '/pairing-code');
        $app->forgetCookies();
        $app->request('POST', '/api/v1/pairing', ['code' => '12345678', 'label' => 'Handy']);

        return $app;
    }

    /**
     * @return array<string, mixed>
     */
    private static function subscription(bool $test = true): array
    {
        return ['endpoint' => self::ENDPOINT, 'keys' => PushKeys::subscriptionKeys(), 'test' => $test];
    }

    public function testSettingsShowRemindersAndPushState(): void
    {
        $app = self::recorderApp();

        $body = AppHarness::json($app->request('GET', '/api/v1/settings'));

        self::assertSame('17:00', $body['target_time']);
        self::assertSame(
            ['before_enabled' => true, 'after_enabled' => true, 'lead_minutes' => 15, 'after_time' => '19:00'],
            $body['reminders'],
        );
        self::assertSame(
            ['public_key' => PushKeys::config()['vapid_public_key'], 'subscribed' => false],
            $body['push'],
        );
    }

    public function testSettingsWithoutPushConfiguration(): void
    {
        $body = AppHarness::json(self::recorderApp(false)->request('GET', '/api/v1/settings'));

        self::assertSame(['public_key' => null, 'subscribed' => false], $body['push']);
    }

    public function testSubscribeSendsTestMessage(): void
    {
        $app = self::recorderApp();

        $response = $app->request('POST', '/api/v1/push/subscription', self::subscription());

        self::assertSame(201, $response->getStatusCode());
        self::assertSame(['subscribed' => true, 'test' => 'sent'], AppHarness::json($response));
        [$subscription, $message] = $app->push->sent[0];
        self::assertSame(self::ENDPOINT, $subscription->endpoint);
        self::assertSame(PushMessage::TEST, $message->kind);
        self::assertSame(PushSubscriptionService::TEST_TTL, $message->ttl);
        self::assertTrue(AppHarness::json($app->request('GET', '/api/v1/settings'))['push']['subscribed']);
        self::assertStringNotContainsString('push.example.org', (string) json_encode($app->logged));
    }

    public function testRefreshWithoutTestSendsNothing(): void
    {
        $app = self::recorderApp();

        $response = $app->request('POST', '/api/v1/push/subscription', self::subscription(false));

        self::assertSame(['subscribed' => true, 'test' => null], AppHarness::json($response));
        self::assertSame([], $app->push->sent);
    }

    public function testExpiredTestRemovesSubscription(): void
    {
        $app = self::recorderApp();
        $app->push->outcomes[2] = new PushOutcome(PushResult::Expired, 'Gone');

        $response = $app->request('POST', '/api/v1/push/subscription', self::subscription());

        self::assertSame('expired', AppHarness::json($response)['test']);
        self::assertFalse(AppHarness::json($app->request('GET', '/api/v1/settings'))['push']['subscribed']);
    }

    public function testFailedTestKeepsSubscription(): void
    {
        $app = self::recorderApp();
        $app->push->outcomes[2] = new PushOutcome(PushResult::Failed, 'Serverfehler');

        $response = $app->request('POST', '/api/v1/push/subscription', self::subscription());

        self::assertSame('failed', AppHarness::json($response)['test']);
        self::assertTrue(AppHarness::json($app->request('GET', '/api/v1/settings'))['push']['subscribed']);
    }

    public function testUnsubscribe(): void
    {
        $app = self::recorderApp();
        $app->request('POST', '/api/v1/push/subscription', self::subscription(false));

        $response = $app->request('DELETE', '/api/v1/push/subscription');

        self::assertSame(['subscribed' => false], AppHarness::json($response));
        self::assertFalse(AppHarness::json($app->request('GET', '/api/v1/settings'))['push']['subscribed']);
    }

    public function testPushNotConfigured(): void
    {
        $response = self::recorderApp(false)->request('POST', '/api/v1/push/subscription', self::subscription());

        self::assertSame(409, $response->getStatusCode());
        self::assertSame(['code' => 'push_not_configured'], AppHarness::json($response));
    }

    public function testAdminDeviceGetsNoReminders(): void
    {
        $app = new AppHarness(PushKeys::config());
        $app->createUser('admin', Role::Admin, self::PASSWORD);
        $app->request('POST', '/api/v1/session', ['password' => self::PASSWORD, 'label' => 'PC']);

        $response = $app->request('POST', '/api/v1/push/subscription', self::subscription());

        self::assertSame(403, $response->getStatusCode());
        self::assertSame(['code' => 'recorder_only'], AppHarness::json($response));
    }

    /**
     * @return iterable<string, array{mixed, mixed}>
     */
    public static function invalidSubscriptions(): iterable
    {
        $keys = PushKeys::subscriptionKeys();
        yield 'ohne https' => ['http://push.example.org/x', $keys];
        yield 'keine Adresse' => ['https://', $keys];
        yield 'zu lang' => ['https://push.example.org/' . str_repeat('a', 2048), $keys];
        yield 'Adresse fehlt' => [null, $keys];
        yield 'Schlüssel fehlen' => [self::ENDPOINT, null];
        yield 'Schlüssel kein Base64url' => [self::ENDPOINT, ['p256dh' => 'ä', 'auth' => $keys['auth']]];
        $short = PushKeys::base64Url(str_repeat("\x04", 33));
        $compressed = PushKeys::base64Url("\x02" . str_repeat('a', 64));
        yield 'Punkt zu kurz' => [self::ENDPOINT, ['p256dh' => $short, 'auth' => $keys['auth']]];
        yield 'Punkt komprimiert' => [self::ENDPOINT, ['p256dh' => $compressed, 'auth' => $keys['auth']]];
        yield 'Geheimnis zu kurz' => [
            self::ENDPOINT,
            ['p256dh' => $keys['p256dh'], 'auth' => PushKeys::base64Url('kurz')],
        ];
        yield 'Geheimnis fehlt' => [self::ENDPOINT, ['p256dh' => $keys['p256dh']]];
    }

    #[DataProvider('invalidSubscriptions')]
    public function testRejectsInvalidSubscription(mixed $endpoint, mixed $keys): void
    {
        $app = self::recorderApp();

        $response = $app->request('POST', '/api/v1/push/subscription', ['endpoint' => $endpoint, 'keys' => $keys]);

        self::assertSame(422, $response->getStatusCode());
        self::assertSame(['code' => 'push_subscription_invalid'], AppHarness::json($response));
    }

    public function testUpdatesReminderPreferences(): void
    {
        $app = self::recorderApp();
        $preferences = [
            'before_enabled' => false,
            'after_enabled' => true,
            'lead_minutes' => 30,
            'after_time' => '19:30',
        ];

        $response = $app->request('PUT', '/api/v1/settings/reminders', $preferences);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame($preferences, AppHarness::json($response)['reminders']);
    }

    public function testRejectsInvalidReminderPreferences(): void
    {
        $app = self::recorderApp();

        $response = $app->request(
            'PUT',
            '/api/v1/settings/reminders',
            ['before_enabled' => true, 'after_enabled' => true, 'lead_minutes' => 7, 'after_time' => '19:00'],
        );

        self::assertSame(422, $response->getStatusCode());
        self::assertSame(['code' => 'reminder_lead_invalid'], AppHarness::json($response));
    }
}
