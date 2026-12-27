<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Cli;

use Gradmesser\Cli\CronCommand;
use Gradmesser\Deploy\UpdateLock;
use Gradmesser\Repository\ScheduledTaskRepository;
use Gradmesser\Scheduling\ScheduledTask;
use Gradmesser\Scheduling\Scheduler;
use Gradmesser\Tests\Support\FixedClock;
use Gradmesser\Tests\Support\TemporaryDirectory;
use Gradmesser\Tests\Support\TestDatabase;
use Gradmesser\Tests\Unit\Scheduling\FakeTask;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

final class CronCommandTest extends TestCase
{
    private string $output = '';
    private ScheduledTaskRepository $states;
    private FixedClock $clock;

    protected function setUp(): void
    {
        $this->states = new ScheduledTaskRepository(TestDatabase::create());
        $this->clock = FixedClock::at('2027-01-10T02:30:00Z');
    }

    /**
     * @param list<ScheduledTask> $tasks
     */
    private function execute(array $tasks, ?UpdateLock $lock = null): int
    {
        $scheduler = new Scheduler($tasks, $this->states, $this->clock, new NullLogger());

        return (new CronCommand(
            $scheduler,
            function (string $text): void {
                $this->output .= $text;
            },
            $lock ?? new UpdateLock(sys_get_temp_dir() . '/gradmesser-keine-sperre/updating'),
        ))->run();
    }

    public function testNothingDuePrintsNothing(): void
    {
        self::assertSame(0, $this->execute([new FakeTask('backup', true, false, null)]));
        self::assertSame('', $this->output);
    }

    public function testReportsDoneAndFailedTasks(): void
    {
        $exit = $this->execute([
            new FakeTask('backup', true, true, 'kaputt'),
            new FakeTask('cleanup', false, true, null),
        ]);

        self::assertSame(1, $exit);
        self::assertSame("Erledigt: cleanup\nFehlgeschlagen: backup\n", $this->output);
    }

    public function testSuccessfulRunExitsWithZero(): void
    {
        self::assertSame(0, $this->execute([new FakeTask('cleanup', false, true, null)]));
        self::assertSame("Erledigt: cleanup\n", $this->output);
    }

    public function testSkippedRunIsNoError(): void
    {
        $now = $this->clock->now();
        $this->states->acquireLock($now, $now->modify('+5 minutes'));

        self::assertSame(0, $this->execute([new FakeTask('cleanup', false, true, null)]));
        self::assertStringContainsString('Übersprungen', $this->output);
    }

    public function testSkipsWhileUpdating(): void
    {
        $directory = new TemporaryDirectory();
        try {
            touch($directory->path . '/updating');
            $task = new FakeTask('cleanup', false, true, null);

            self::assertSame(0, $this->execute([$task], new UpdateLock($directory->path . '/updating')));
            self::assertSame("Übersprungen: Gradmesser wird gerade aktualisiert.\n", $this->output);
            self::assertSame(0, $task->runs);
        } finally {
            $directory->remove();
        }
    }
}
