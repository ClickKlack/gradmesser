<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Http;

use Gradmesser\Auth\Role;
use Gradmesser\Tests\Support\AppHarness;
use Gradmesser\Tests\Support\MailConfig;
use PHPUnit\Framework\TestCase;

final class ReportDeliveryApiTest extends TestCase
{
    private const PASSWORD = 'ein-langes-testpasswort';

    /**
     * @param array<string, mixed> $config
     */
    private static function adminApp(array $config = MailConfig::VALUES): AppHarness
    {
        $app = new AppHarness($config, '2027-01-02T09:00:00Z');
        $app->createUser('admin', Role::Admin, self::PASSWORD);
        $app->request('POST', '/api/v1/session', ['password' => self::PASSWORD, 'label' => 'PC']);

        return $app;
    }

    private static function recorderApp(): AppHarness
    {
        $app = new AppHarness(MailConfig::VALUES, '2027-01-02T09:00:00Z');
        $recorder = $app->createUser('recorder', Role::Recorder);
        $app->createUser('admin', Role::Admin, self::PASSWORD);
        $app->request('POST', '/api/v1/session', ['password' => self::PASSWORD, 'label' => 'PC']);
        $app->request('POST', '/api/v1/admin/users/' . $recorder->id . '/pairing-code');
        $app->forgetCookies();
        $app->request('POST', '/api/v1/pairing', ['code' => '12345678', 'label' => 'Handy']);

        return $app;
    }

    public function testRecorderSeesAndChangesRecipient(): void
    {
        $app = self::recorderApp();
        self::assertNull(AppHarness::json($app->request('GET', '/api/v1/settings'))['report_recipient']);

        $response = $app->request('PUT', '/api/v1/settings/report-recipient', [
            'report_recipient' => 'recorder@example.org',
        ]);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('recorder@example.org', AppHarness::json($response)['report_recipient']);
        self::assertSame(
            'recorder@example.org',
            AppHarness::json($app->request('GET', '/api/v1/settings'))['report_recipient'],
        );
    }

    public function testAdminChangesRecipientAndRejectsInvalid(): void
    {
        $app = self::adminApp();

        $invalid = $app->request('PUT', '/api/v1/settings/report-recipient', ['report_recipient' => 'kaputt']);
        self::assertSame(422, $invalid->getStatusCode());
        self::assertSame(['code' => 'report_recipient_invalid'], AppHarness::json($invalid));

        $app->request('PUT', '/api/v1/settings/report-recipient', ['report_recipient' => 'recorder@example.org']);
        $cleared = $app->request('PUT', '/api/v1/settings/report-recipient', ['report_recipient' => null]);
        self::assertNull(AppHarness::json($cleared)['report_recipient']);
    }

    public function testStatusAndSendNow(): void
    {
        $app = self::adminApp();
        self::assertSame(
            ['recipient' => null, 'deliveries' => [], 'max_attempts' => 5],
            AppHarness::json($app->request('GET', '/api/v1/admin/report/status')),
        );
        $app->request('PUT', '/api/v1/settings/report-recipient', ['report_recipient' => 'recorder@example.org']);

        $response = $app->request('POST', '/api/v1/admin/report/send', ['month' => '2026-12']);

        self::assertSame(200, $response->getStatusCode());
        $body = AppHarness::json($response);
        self::assertSame('recorder@example.org', $body['recipient']);
        self::assertSame(
            ['year' => 2026, 'month' => 12, 'status' => 'sent', 'attempts' => 1, 'last_error' => null,
                'sent_at' => '2027-01-02T09:00:00Z', 'updated_at' => '2027-01-02T09:00:00Z'],
            $body['deliveries'][0],
        );
        self::assertSame('Temperaturen Dezember 2026', $app->mailer->sent[0]->subject);
        self::assertSame('Monatsliste verschickt', end($app->logged)['message'] ?? null);
    }

    public function testSendRejectsInvalidMonthAndMissingSetup(): void
    {
        $app = self::adminApp();
        self::assertSame(
            ['code' => 'report_month_invalid'],
            AppHarness::json($app->request('POST', '/api/v1/admin/report/send', ['month' => '2027-02'])),
        );
        $missing = $app->request('POST', '/api/v1/admin/report/send', ['month' => '2026-12']);
        self::assertSame(409, $missing->getStatusCode());
        self::assertSame(['code' => 'report_recipient_missing'], AppHarness::json($missing));

        $unconfigured = self::adminApp([]);
        $unconfigured->request('PUT', '/api/v1/settings/report-recipient', ['report_recipient' => 'r@example.org']);
        $response = $unconfigured->request('POST', '/api/v1/admin/report/send', []);
        self::assertSame(409, $response->getStatusCode());
        self::assertSame(['code' => 'mail_not_configured'], AppHarness::json($response));
    }

    public function testFailedSendReportsDetailWithoutAddress(): void
    {
        $app = self::adminApp();
        $app->request('PUT', '/api/v1/settings/report-recipient', ['report_recipient' => 'recorder@example.org']);
        $app->mailer->failWith = 'Empfänger recorder@example.org abgelehnt';

        $response = $app->request('POST', '/api/v1/admin/report/send', ['month' => '2026-12']);

        self::assertSame(502, $response->getStatusCode());
        $body = AppHarness::json($response);
        self::assertSame('mail_failed', $body['code']);
        self::assertSame('Empfänger [Adresse] abgelehnt', $body['detail']);
        self::assertSame('failed', $body['deliveries'][0]['status']);
        self::assertStringNotContainsString('recorder@example.org', json_encode($app->logged, JSON_THROW_ON_ERROR));
    }

    public function testOnlyAdminSeesStatusAndSends(): void
    {
        $app = self::recorderApp();

        self::assertSame(403, $app->request('GET', '/api/v1/admin/report/status')->getStatusCode());
        self::assertSame(403, $app->request('POST', '/api/v1/admin/report/send', [])->getStatusCode());
    }
}
