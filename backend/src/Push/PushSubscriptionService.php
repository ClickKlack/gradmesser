<?php

declare(strict_types=1);

namespace Gradmesser\Push;

use Gradmesser\Auth\Identity;
use Gradmesser\Auth\Role;
use Gradmesser\Clock\Clock;
use Gradmesser\Config\Config;
use Gradmesser\Repository\PushSubscriptionRepository;
use InvalidArgumentException;

/**
 * Erinnerung ein- und ausschalten (SPEC 5.7). Nach dem Einschalten folgt eine
 * Testnachricht, damit der Vater sofort sieht, dass es klappt.
 */
final class PushSubscriptionService
{
    /** Eine Testnachricht, die erst Stunden später ankommt, verwirrt nur. */
    public const TEST_TTL = 300;
    private const MAX_ENDPOINT_LENGTH = 2048;

    public function __construct(
        private readonly PushSubscriptionRepository $subscriptions,
        private readonly PushSender $sender,
        private readonly Config $config,
        private readonly Clock $clock,
    ) {
    }

    public function isConfigured(): bool
    {
        return $this->config->pushSettings() !== null;
    }

    public function isSubscribed(Identity $identity): bool
    {
        return $this->subscriptions->findForDevice($identity->device->id) !== null;
    }

    /**
     * @throws InvalidArgumentException mit dem Fehlercode als Meldung
     * @return PushResult|null Ergebnis der Testnachricht, null ohne Test
     */
    public function subscribe(Identity $identity, mixed $endpoint, mixed $keys, bool $test): ?PushResult
    {
        if ($identity->user->role !== Role::Recorder) {
            throw new InvalidArgumentException('recorder_only');
        }
        [$endpoint, $publicKey, $authToken] = self::validate($endpoint, $keys);
        $deviceId = $identity->device->id;
        $this->subscriptions->save($deviceId, $endpoint, $publicKey, $authToken, $this->clock->now());
        if (!$test) {
            return null;
        }
        $subscription = $this->subscriptions->findForDevice($deviceId);
        assert($subscription !== null);
        $outcome = $this->sender->send($subscription, new PushMessage(PushMessage::TEST, null, self::TEST_TTL));
        if ($outcome->result === PushResult::Sent) {
            $this->subscriptions->recordSuccess($subscription->id, $this->clock->now());
        }
        if ($outcome->result === PushResult::Expired) {
            $this->subscriptions->delete($subscription->id);
        }

        return $outcome->result;
    }

    public function unsubscribe(Identity $identity): void
    {
        $this->subscriptions->deleteForDevice($identity->device->id);
    }

    /**
     * @return array{string, string, string}
     */
    private static function validate(mixed $endpoint, mixed $keys): array
    {
        if (
            !is_string($endpoint)
            || strlen($endpoint) > self::MAX_ENDPOINT_LENGTH
            || !str_starts_with($endpoint, 'https://')
            || filter_var($endpoint, FILTER_VALIDATE_URL) === false
        ) {
            throw new InvalidArgumentException('push_subscription_invalid');
        }
        $publicKey = is_array($keys) ? ($keys['p256dh'] ?? null) : null;
        $authToken = is_array($keys) ? ($keys['auth'] ?? null) : null;
        // P-256-Punkt unkomprimiert (65 Byte, beginnt mit 0x04) und 16 Byte Geheimnis.
        $point = is_string($publicKey) ? self::base64Url($publicKey) : null;
        $secret = is_string($authToken) ? self::base64Url($authToken) : null;
        $validPoint = $point !== null && strlen($point) === 65 && $point[0] === "\x04";
        if (!$validPoint || $secret === null || strlen($secret) !== 16) {
            throw new InvalidArgumentException('push_subscription_invalid');
        }

        return [$endpoint, $publicKey, $authToken];
    }

    private static function base64Url(string $value): ?string
    {
        if (preg_match('/^[A-Za-z0-9_-]+={0,2}$/', $value) !== 1) {
            return null;
        }
        $decoded = base64_decode(strtr($value, '-_', '+/'), true);

        return $decoded === false ? null : $decoded;
    }
}
