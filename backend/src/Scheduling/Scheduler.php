<?php

declare(strict_types=1);

namespace Gradmesser\Scheduling;

use DateInterval;
use DateTimeZone;
use Gradmesser\Bootstrap;
use Gradmesser\Clock\Clock;
use Gradmesser\Repository\ScheduledTaskRepository;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Ein Lauf des gemeinsamen Crons (SPEC 9a): prüft jede Aufgabe in fester
 * Reihenfolge und führt die fälligen aus. Ein Fehler in einer Aufgabe stoppt
 * die anderen nicht, und pro Lauf gibt es höchstens eine lange Aufgabe.
 */
final class Scheduler
{
    /** Name des Eintrags, an dem der Admin den letzten Lauf erkennt. */
    public const HEARTBEAT = 'cron';
    /** Eine verwaiste Sperre verfällt nach 10 Minuten. */
    private const LOCK_MINUTES = 10;

    /**
     * @param list<ScheduledTask> $tasks Reihenfolge wie in SPEC 9a
     */
    public function __construct(
        private readonly array $tasks,
        private readonly ScheduledTaskRepository $states,
        private readonly Clock $clock,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function run(): RunResult
    {
        $started = $this->clock->now();
        if (!$this->states->acquireLock($started, $started->add(new DateInterval('PT' . self::LOCK_MINUTES . 'M')))) {
            $this->logger->info('Cron übersprungen: ein anderer Lauf ist aktiv');

            return new RunResult(true, [], []);
        }
        try {
            $this->states->recordStart(self::HEARTBEAT, $started);
            $result = $this->runTasks();
            $this->states->recordSuccess(self::HEARTBEAT, $this->clock->now());

            return $result;
        } finally {
            $this->states->releaseLock();
        }
    }

    private function runTasks(): RunResult
    {
        $ran = [];
        $failed = [];
        $longDone = false;
        foreach ($this->tasks as $task) {
            if ($task->isLong() && $longDone) {
                continue;
            }
            $now = $this->localNow();
            if (!$task->isDue($this->states->find($task->name()), $now)) {
                continue;
            }
            $longDone = $longDone || $task->isLong();
            $this->states->recordStart($task->name(), $now);
            try {
                $task->run($now);
                $this->states->recordSuccess($task->name(), $this->clock->now());
                $ran[] = $task->name();
            } catch (Throwable $exception) {
                $this->states->recordFailure($task->name(), $this->clock->now(), $exception->getMessage());
                $this->logger->error('Geplante Aufgabe fehlgeschlagen', [
                    'task' => $task->name(),
                    'error' => $exception->getMessage(),
                ]);
                $failed[] = $task->name();
            }
        }

        return new RunResult(false, $ran, $failed);
    }

    private function localNow(): \DateTimeImmutable
    {
        return $this->clock->now()->setTimezone(new DateTimeZone(Bootstrap::TIMEZONE));
    }
}
