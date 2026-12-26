<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Reminders;

use Gradmesser\Push\PushMessage;
use Gradmesser\Push\PushOutcome;
use Gradmesser\Push\PushResult;
use Gradmesser\Reminders\ReminderRunResult;
use Gradmesser\Reminders\ReminderService;
use Gradmesser\Tests\Support\FixedClock;
use Gradmesser\Tests\Support\Sql;
use PDO;
use PHPUnit\Framework\TestCase;

final class ReminderServiceTest extends TestCase
{
    private ReminderFixture $fixture;

    protected function setUp(): void
    {
        // 15.01.2027, 16:45 Uhr in Berlin, der Server rechnet in UTC.
        $this->fixture = new ReminderFixture(FixedClock::at('2027-01-15T15:45:00Z'));
    }

    private function runOnce(): ReminderRunResult
    {
        return $this->fixture->service->run($this->fixture->clock->now());
    }

    public function testSendsBeforeReminderToEveryRecorderDevice(): void
    {
        $result = $this->runOnce();

        self::assertSame(2, $result->sent);
        self::assertSame([], $result->failures);
        self::assertSame([1, 2], $this->fixture->sentTo());
        $message = $this->fixture->sender->sent[0][1];
        self::assertSame(PushMessage::BEFORE, $message->kind);
        self::assertSame('2027-01-15', $message->readingDate);
        self::assertSame(15, $message->leadMinutes);
        // Gültig bis 17:00 Uhr, damit nichts Veraltetes ankommt.
        self::assertSame(900, $message->ttl);
        self::assertSame(
            ['2027-01-15T15:45:00Z', '2027-01-15T15:45:00Z'],
            Sql::query(
                $this->fixture->pdo,
                'SELECT last_success_at FROM push_subscriptions WHERE device_id IN (1, 2) ORDER BY device_id',
            )->fetchAll(PDO::FETCH_COLUMN),
        );
    }

    public function testManyCronRunsSendOnlyOnce(): void
    {
        $this->runOnce();
        for ($minute = 0; $minute < 14; $minute++) {
            $this->fixture->clock->advance('+1 minute');
            self::assertSame(0, $this->runOnce()->sent);
        }

        self::assertCount(2, $this->fixture->sender->sent);
    }

    public function testAfterReminderTtlEndsAtNine(): void
    {
        $this->fixture->clock->advance('+3 hours');

        $this->runOnce();

        $message = $this->fixture->sender->sent[0][1];
        self::assertSame(PushMessage::AFTER, $message->kind);
        self::assertNull($message->leadMinutes);
        self::assertSame(3600 + 900, $message->ttl);
    }

    public function testNothingWhenReadingAlreadyExists(): void
    {
        $this->fixture->addReading('2027-01-15');

        self::assertSame(0, $this->runOnce()->sent);
        self::assertSame([], $this->fixture->sender->sent);
    }

    public function testNothingOutsideWindow(): void
    {
        $this->fixture->clock->advance('+15 minutes');

        self::assertSame(0, $this->runOnce()->sent);
        self::assertSame([], $this->fixture->sender->sent);
    }

    public function testFailedSendIsRetriedInNextRun(): void
    {
        $this->fixture->sender->outcomes[2] = new PushOutcome(PushResult::Failed, 'Zeitüberschreitung');

        $result = $this->runOnce();

        self::assertSame(1, $result->sent);
        self::assertSame(['Gerät 2: Zeitüberschreitung'], $result->failures);

        unset($this->fixture->sender->outcomes[2]);
        $this->fixture->clock->advance('+5 minutes');
        $retry = $this->runOnce();

        self::assertSame(1, $retry->sent);
        self::assertSame([1, 2, 2], $this->fixture->sentTo());
    }

    public function testExpiredSubscriptionIsRemoved(): void
    {
        $this->fixture->sender->outcomes[1] = new PushOutcome(PushResult::Expired);

        $result = $this->runOnce();

        self::assertSame(1, $result->sent);
        self::assertSame([], $result->failures);
        self::assertNull($this->fixture->subscriptions->findForDevice(1));
        self::assertNotNull($this->fixture->subscriptions->findForDevice(2));
    }

    public function testDueFollowsStoredPreferences(): void
    {
        self::assertCount(1, $this->fixture->service->due($this->fixture->clock->now()));

        $this->fixture->preferences->set(
            ['before_enabled' => false, 'after_enabled' => true, 'lead_minutes' => 15, 'after_time' => '19:00'],
        );

        self::assertSame([], $this->fixture->service->due($this->fixture->clock->now()));
    }

    public function testSendNowIgnoresWindowAndLeavesNoRecord(): void
    {
        $this->fixture->clock->advance('+6 hours');

        $outcomes = $this->fixture->service->sendNow(PushMessage::BEFORE, '2027-01-20', $this->fixture->clock->now());
        $this->fixture->service->sendNow(PushMessage::AFTER, '2027-01-20', $this->fixture->clock->now());

        self::assertSame([1, 2], array_keys($outcomes));
        self::assertSame(PushResult::Sent, $outcomes[1]->result);
        [$before, $after] = [$this->fixture->sender->sent[0][1], $this->fixture->sender->sent[2][1]];
        self::assertSame(
            ['2027-01-20', 15, ReminderService::MANUAL_TTL],
            [$before->readingDate, $before->leadMinutes, $before->ttl],
        );
        self::assertNull($after->leadMinutes);
        self::assertSame(0, Sql::query($this->fixture->pdo, 'SELECT count(*) FROM reminders')->fetchColumn());
    }
}
