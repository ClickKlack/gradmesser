<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Push;

use Gradmesser\Push\PushMessage;
use Gradmesser\Push\PushResult;
use Gradmesser\Push\PushSubscription;
use Gradmesser\Push\UnconfiguredPushSender;
use PHPUnit\Framework\TestCase;

final class UnconfiguredPushSenderTest extends TestCase
{
    public function testAlwaysFailsWithReason(): void
    {
        $outcome = (new UnconfiguredPushSender())->send(
            new PushSubscription(1, 2, 'https://push.example.org/x', 'p', 'a'),
            new PushMessage(PushMessage::TEST, null, 60),
        );

        self::assertSame(PushResult::Failed, $outcome->result);
        self::assertSame(UnconfiguredPushSender::REASON, $outcome->reason);
    }
}
