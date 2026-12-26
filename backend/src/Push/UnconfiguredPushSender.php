<?php

declare(strict_types=1);

namespace Gradmesser\Push;

/** Steht für den Versand, solange keine VAPID-Schlüssel eingerichtet sind. */
final class UnconfiguredPushSender implements PushSender
{
    public const REASON = 'Push ist nicht eingerichtet.';

    public function send(PushSubscription $subscription, PushMessage $message): PushOutcome
    {
        return new PushOutcome(PushResult::Failed, self::REASON);
    }
}
