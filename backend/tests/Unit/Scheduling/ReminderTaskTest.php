<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Scheduling;

use DateTimeImmutable;
use Gradmesser\Push\PushOutcome;
use Gradmesser\Push\PushResult;
use Gradmesser\Scheduling\ReminderTask;
use Gradmesser\Scheduling\TaskState;
use Gradmesser\Tests\Support\FixedClock;
use Gradmesser\Tests\Unit\Reminders\ReminderFixture;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ReminderTaskTest extends TestCase
{
    private ReminderFixture $fixture;
    private ReminderTask $task;

    protected function setUp(): void
    {
        $this->fixture = new ReminderFixture(FixedClock::at('2027-01-15T15:45:00Z'));
        $this->task = new ReminderTask($this->fixture->service);
    }

    public function testIsShortTaskNamedReminders(): void
    {
        self::assertSame('reminders', $this->task->name());
        self::assertFalse($this->task->isLong());
    }

    public function testIsDueOnlyInsideWindowWhateverRanBefore(): void
    {
        $minuteAgo = new DateTimeImmutable('2027-01-15T15:44:00Z');
        $ranToday = new TaskState('reminders', $minuteAgo, $minuteAgo);

        self::assertTrue($this->task->isDue($ranToday, $this->fixture->clock->now()));
        $this->fixture->clock->advance('+15 minutes');
        self::assertFalse($this->task->isDue($ranToday, $this->fixture->clock->now()));
    }

    public function testRunSends(): void
    {
        $this->task->run($this->fixture->clock->now());

        self::assertSame([1, 2], $this->fixture->sentTo());
    }

    public function testFailuresAreReportedAfterServingTheOthers(): void
    {
        $this->fixture->sender->outcomes[1] = new PushOutcome(PushResult::Failed, 'HTTP 500');

        try {
            $this->task->run($this->fixture->clock->now());
            self::fail('Fehler erwartet');
        } catch (RuntimeException $exception) {
            self::assertSame('Gerät 1: HTTP 500', $exception->getMessage());
        }
        self::assertSame([1, 2], $this->fixture->sentTo());
    }
}
