<?php

declare(strict_types=1);

namespace Gradmesser\Push;

use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Throwable;

/**
 * Versand über minishlink/web-push. Der HTTP-Client wird übergeben statt
 * gesucht, damit klar ist, was im Einsatz ist, und Tests ohne Netz laufen.
 */
final class WebPushSender implements PushSender
{
    public function __construct(
        private readonly PushSettings $settings,
        private readonly ClientInterface $client,
        private readonly RequestFactoryInterface $requestFactory,
        private readonly StreamFactoryInterface $streamFactory,
    ) {
    }

    public function send(PushSubscription $subscription, PushMessage $message): PushOutcome
    {
        try {
            $webPush = new WebPush(
                ['VAPID' => [
                    'subject' => $this->settings->subject,
                    'publicKey' => $this->settings->publicKey,
                    'privateKey' => $this->settings->privateKey,
                ]],
                [],
                $this->client,
                $this->requestFactory,
                $this->streamFactory,
            );
            $report = $webPush->sendOneNotification(
                new Subscription(
                    $subscription->endpoint,
                    $subscription->publicKey,
                    $subscription->authToken,
                    'aes128gcm',
                ),
                $message->payload(),
                // Hohe Dringlichkeit, damit Android die Nachricht nicht bis zum nächsten Aufwachen zurückhält.
                ['TTL' => max(0, $message->ttl), 'urgency' => 'high'],
            );
        } catch (Throwable $exception) {
            return new PushOutcome(PushResult::Failed, $exception->getMessage());
        }
        if ($report->isSuccess()) {
            return new PushOutcome(PushResult::Sent);
        }

        return new PushOutcome(
            $report->isSubscriptionExpired() ? PushResult::Expired : PushResult::Failed,
            $report->getReason(),
        );
    }
}
