<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Http;

use Gradmesser\Auth\Role;
use Gradmesser\Tests\Support\AppHarness;
use Gradmesser\Tests\Support\MailConfig;
use PHPUnit\Framework\TestCase;

final class MailApiTest extends TestCase
{
    private const PASSWORD = 'ein-langes-testpasswort';

    private static function adminApp(bool $configured = true): AppHarness
    {
        $app = new AppHarness($configured ? MailConfig::VALUES : []);
        $app->createUser('admin', Role::Admin, self::PASSWORD);
        $app->request('POST', '/api/v1/session', ['password' => self::PASSWORD, 'label' => 'PC']);

        return $app;
    }

    public function testSendsTestMailToAdmin(): void
    {
        $app = self::adminApp();

        $response = $app->request('POST', '/api/v1/admin/mail/test');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['sent' => true], AppHarness::json($response));
        self::assertSame('admin@example.org', $app->mailer->sent[0]->to ?? null);
    }

    public function testReportsMissingConfiguration(): void
    {
        $app = self::adminApp(false);

        $response = $app->request('POST', '/api/v1/admin/mail/test');

        self::assertSame(409, $response->getStatusCode());
        self::assertSame(['code' => 'mail_not_configured'], AppHarness::json($response));
    }

    public function testReportsFailureWithReason(): void
    {
        $app = self::adminApp();
        $app->mailer->failWith = 'Mailversand fehlgeschlagen: SMTP Error: Could not authenticate.';

        $response = $app->request('POST', '/api/v1/admin/mail/test');

        self::assertSame(502, $response->getStatusCode());
        self::assertSame(
            ['code' => 'mail_failed', 'detail' => 'Mailversand fehlgeschlagen: SMTP Error: Could not authenticate.'],
            AppHarness::json($response),
        );
        self::assertStringNotContainsString('example.org', (string) json_encode($app->logged));
    }

    public function testOnlyAdminMaySendTestMail(): void
    {
        $app = new AppHarness(MailConfig::VALUES);

        self::assertSame(401, $app->request('POST', '/api/v1/admin/mail/test')->getStatusCode());
        self::assertSame([], $app->mailer->sent);
    }

    public function testPairingNotifiesAdmin(): void
    {
        $app = self::adminApp();
        $recorder = $app->createUser('recorder', Role::Recorder);
        $app->request('POST', '/api/v1/admin/users/' . $recorder->id . '/pairing-code');
        $app->forgetCookies();

        $paired = $app->request('POST', '/api/v1/pairing', ['code' => '12345678', 'label' => 'Handy']);

        self::assertSame(201, $paired->getStatusCode());
        self::assertCount(1, $app->mailer->sent);
        self::assertStringContainsString('„Handy“', $app->mailer->sent[0]->body);
    }

    public function testPairingSucceedsWhenMailFails(): void
    {
        $app = self::adminApp();
        $recorder = $app->createUser('recorder', Role::Recorder);
        $app->request('POST', '/api/v1/admin/users/' . $recorder->id . '/pairing-code');
        $app->forgetCookies();
        $app->mailer->failWith = 'Server antwortet nicht';

        $paired = $app->request('POST', '/api/v1/pairing', ['code' => '12345678', 'label' => 'Handy']);

        self::assertSame(201, $paired->getStatusCode());
    }
}
