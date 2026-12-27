<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Support;

use Gradmesser\Push\PushMessage;
use Gradmesser\Push\PushOutcome;
use Gradmesser\Push\PushResult;
use Gradmesser\Push\PushSender;
use Gradmesser\Push\PushSubscription;

/** Merkt sich Nachrichten statt sie zu verschicken; das Ergebnis ist einstellbar. */
final class FakePushSender implements PushSender
{
    /** @var list<array{PushSubscription, PushMessage}> */
    public array $sent = [];
    /** @var array<int, PushOutcome> Ergebnis je Gerät, sonst Erfolg */
    public array $outcomes = [];

    public function send(PushSubscription $subscription, PushMessage $message): PushOutcome
    {
        $this->sent[] = [$subscription, $message];

        return $this->outcomes[$subscription->deviceId] ?? new PushOutcome(PushResult::Sent);
    }
}
