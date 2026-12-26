<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Scheduling;

use DateTimeImmutable;
use Gradmesser\Repository\ScheduledTaskRepository;
use Gradmesser\Scheduling\ScheduledTask;
use Gradmesser\Scheduling\Scheduler;
use Gradmesser\Tests\Support\FixedClock;
use Gradmesser\Tests\Support\TestDatabase;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Stringable;

final class SchedulerTest extends TestCase
{
    private ScheduledTaskRepository $states;
    private FixedClock $clock;
    /** @var list<string> */
    private array $errors = [];

    protected function setUp(): void
    {
        $this->states = new ScheduledTaskRepository(TestDatabase::create());
        $this->clock = FixedClock::at('2027-01-10T02:30:00Z');
    }

    /**
     * @param list<ScheduledTask> $tasks
     */
    private function scheduler(array $tasks): Scheduler
    {
        $errors = &$this->errors;
        $logger = new class ($errors) extends AbstractLogger {
            /** @param list<string> $errors */
            public function __construct(private array &$errors)
            {
            }

            public function log($level, string|Stringable $message, array $context = []): void
            {
                if ($level === 'error') {
                    $this->errors[] = (string) $message . ' ' . json_encode($context);
                }
            }
        };

        return new Scheduler($tasks, $this->states, $this->clock, $logger);
    }

    private static function task(string $name, bool $long = false, bool $due = true, ?string $fails = null): FakeTask
    {
        return new FakeTask($name, $long, $due, $fails);
    }

    public function testRunsDueTasksInOrderAndRecordsHeartbeat(): void
    {
        $first = self::task('reminder');
        $skipped = self::task('weather', due: false);
        $second = self::task('cleanup');

        $result = $this->scheduler([$first, $skipped, $second])->run();

        self::assertSame(['skipped' => false, 'ran' => ['reminder', 'cleanup'], 'failed' => []], $result->toArray());
        self::assertSame(1, $first->runs);
        self::assertSame(0, $skipped->runs);
        self::assertNotNull($this->states->find(Scheduler::HEARTBEAT)->lastSuccessAt);
        self::assertNotNull($this->states->find('reminder')->lastSuccessAt);
        self::assertNull($this->states->find('weather')->lastStartedAt);
    }

    public function testTasksSeeBerlinTime(): void
    {
        $task = self::task('backup');

        $this->scheduler([$task])->run();

        self::assertSame('2027-01-10 03:30', $task->ranAt?->format('Y-m-d H:i'));
    }

    public function testOnlyOneLongTaskPerRun(): void
    {
        $backup = self::task('backup', long: true);
        $report = self::task('report', long: true);
        $cleanup = self::task('cleanup');

        $result = $this->scheduler([$backup, $report, $cleanup])->run();

        self::assertSame(['backup', 'cleanup'], $result->ran);
        self::assertSame(0, $report->runs);
    }

    public function testLongTaskThatIsNotDueLeavesRoomForTheNext(): void
    {
        $result = $this->scheduler([self::task('backup', long: true, due: false), self::task('report', long: true)])
            ->run();

        self::assertSame(['report'], $result->ran);
    }

    public function testFailureIsRecordedAndDoesNotStopOtherTasks(): void
    {
        $result = $this->scheduler([self::task('backup', fails: 'Ordner fehlt'), self::task('cleanup')])->run();

        self::assertSame(['cleanup'], $result->ran);
        self::assertSame(['backup'], $result->failed);
        $state = $this->states->find('backup');
        self::assertSame('Ordner fehlt', $state->lastError);
        self::assertSame(1, $state->failuresToday);
        self::assertCount(1, $this->errors);
        self::assertStringContainsString('backup', $this->errors[0]);
    }

    public function testSkipsWhileAnotherRunHoldsTheLock(): void
    {
        $now = $this->clock->now();
        $this->states->acquireLock($now, $now->modify('+5 minutes'));
        $task = self::task('backup');

        $result = $this->scheduler([$task])->run();

        self::assertTrue($result->skipped);
        self::assertSame(0, $task->runs);
    }

    public function testReleasesLockAfterRun(): void
    {
        $this->scheduler([self::task('cleanup')])->run();

        $now = $this->clock->now();
        self::assertTrue($this->states->acquireLock($now, $now->modify('+1 minute')));
    }

    public function testTaskReceivesItsStoredState(): void
    {
        $this->states->recordStart('backup', new DateTimeImmutable('2027-01-09T02:00:00Z'));
        $this->states->recordSuccess('backup', new DateTimeImmutable('2027-01-09T02:01:00Z'));
        $task = self::task('backup');

        $this->scheduler([$task])->run();

        self::assertEquals(new DateTimeImmutable('2027-01-09T02:01:00Z'), $task->seenState?->lastSuccessAt);
    }
}
