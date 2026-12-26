<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Push;

use Gradmesser\Push\PushMessage;
use Gradmesser\Push\PushResult;
use Gradmesser\Push\PushSettings;
use Gradmesser\Push\PushSubscription;
use Gradmesser\Push\WebPushSender;
use Gradmesser\Tests\Support\PushKeys;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Slim\Psr7\Factory\RequestFactory;
use Slim\Psr7\Factory\StreamFactory;

final class WebPushSenderTest extends TestCase
{
    private RecordingClient $client;

    protected function setUp(): void
    {
        $this->client = new RecordingClient();
    }

    private function sender(): WebPushSender
    {
        $keys = PushKeys::config();

        return new WebPushSender(
            new PushSettings($keys['vapid_public_key'], $keys['vapid_private_key'], $keys['vapid_subject']),
            $this->client,
            new RequestFactory(),
            new StreamFactory(),
        );
    }

    private static function subscription(): PushSubscription
    {
        $keys = PushKeys::subscriptionKeys();

        return new PushSubscription(1, 2, 'https://push.example.org/send/abc', $keys['p256dh'], $keys['auth']);
    }

    public function testSendsEncryptedUrgentMessageWithTtlAndVapid(): void
    {
        $outcome = $this->sender()->send(self::subscription(), new PushMessage('before', '2027-03-15', 900));

        self::assertSame(PushResult::Sent, $outcome->result);
        $request = $this->client->requests[0];
        self::assertSame('POST', $request->getMethod());
        self::assertSame('https://push.example.org/send/abc', (string) $request->getUri());
        self::assertSame('900', $request->getHeaderLine('TTL'));
        self::assertSame('high', $request->getHeaderLine('Urgency'));
        self::assertSame('aes128gcm', $request->getHeaderLine('Content-Encoding'));
        self::assertStringStartsWith('vapid t=', $request->getHeaderLine('Authorization'));
        // Verschlüsselt: Der Klartext steht nicht im Rumpf.
        self::assertStringNotContainsString('2027-03-15', (string) $request->getBody());
    }

    public function testNegativeTtlBecomesZero(): void
    {
        $this->sender()->send(self::subscription(), new PushMessage('after', '2027-03-15', -5));

        self::assertSame('0', $this->client->requests[0]->getHeaderLine('TTL'));
    }

    /**
     * @return iterable<string, array{int, PushResult}>
     */
    public static function statuses(): iterable
    {
        yield 'abgelaufen 410' => [410, PushResult::Expired];
        yield 'unbekannt 404' => [404, PushResult::Expired];
        yield 'Serverfehler' => [500, PushResult::Failed];
        yield 'zu groß' => [413, PushResult::Failed];
    }

    #[DataProvider('statuses')]
    public function testMapsServiceAnswers(int $status, PushResult $expected): void
    {
        $this->client->status = $status;

        $outcome = $this->sender()->send(self::subscription(), new PushMessage('test', null, 300));

        self::assertSame($expected, $outcome->result);
        self::assertNotSame('', $outcome->reason);
    }

    public function testNetworkErrorIsFailure(): void
    {
        $this->client->fail = true;

        $outcome = $this->sender()->send(self::subscription(), new PushMessage('test', null, 300));

        self::assertSame(PushResult::Failed, $outcome->result);
        self::assertStringContainsString('Netz weg', $outcome->reason);
    }

    public function testBrokenSubscriptionKeysAreFailure(): void
    {
        $broken = new PushSubscription(1, 2, 'https://push.example.org/send/abc', 'kaputt', 'kaputt');

        $outcome = $this->sender()->send($broken, new PushMessage('test', null, 300));

        self::assertSame(PushResult::Failed, $outcome->result);
        self::assertSame([], $this->client->requests);
    }

    public function testPayloadCarriesKindDateAndLead(): void
    {
        self::assertSame(
            '{"kind":"before","reading_date":"2027-03-15","lead_minutes":15}',
            (new PushMessage('before', '2027-03-15', 1, 15))->payload(),
        );
        self::assertSame(
            '{"kind":"test","reading_date":null,"lead_minutes":null}',
            (new PushMessage('test', null, 1))->payload(),
        );
    }
}
