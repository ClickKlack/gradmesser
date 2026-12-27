<?php

declare(strict_types=1);

namespace Gradmesser\Push;

/** Versand als Abhängigkeit, damit Tests ohne Netz auskommen (CLAUDE.md, Kapitel 4). */
interface PushSender
{
    public function send(PushSubscription $subscription, PushMessage $message): PushOutcome;
}
