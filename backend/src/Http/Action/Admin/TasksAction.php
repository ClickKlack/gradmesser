<?php

declare(strict_types=1);

namespace Gradmesser\Http\Action\Admin;

use DateTimeImmutable;
use Gradmesser\Clock\Clock;
use Gradmesser\Database\Timestamp;
use Gradmesser\Http\JsonResponder;
use Gradmesser\Repository\ScheduledTaskRepository;
use Gradmesser\Scheduling\Scheduler;
use Gradmesser\Scheduling\TaskState;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * GET /admin/tasks: letzter Erfolg je Aufgabe und Warnung, wenn der Cron seit
 * mehr als zwei Stunden nicht gelaufen ist (SPEC 9a).
 */
final class TasksAction
{
    private const STALE_SECONDS = 2 * 3600;

    public function __construct(
        private readonly ScheduledTaskRepository $states,
        private readonly Clock $clock,
        private readonly JsonResponder $responder,
    ) {
    }

    public function __invoke(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $heartbeat = $this->states->find(Scheduler::HEARTBEAT);
        $lastRun = $heartbeat->lastStartedAt;
        $tasks = array_values(array_filter(
            $this->states->all(),
            static fn (TaskState $state): bool => $state->name !== Scheduler::HEARTBEAT,
        ));

        return $this->responder->respond($response, [
            'cron' => [
                'last_run_at' => self::time($lastRun),
                'stale' => $lastRun === null
                    || $this->clock->now()->getTimestamp() - $lastRun->getTimestamp() > self::STALE_SECONDS,
            ],
            'tasks' => array_map(static fn (TaskState $state): array => [
                'name' => $state->name,
                'last_started_at' => self::time($state->lastStartedAt),
                'last_success_at' => self::time($state->lastSuccessAt),
                'last_failure_at' => self::time($state->lastFailureAt),
                'last_error' => $state->lastError,
            ], $tasks),
        ]);
    }

    private static function time(?DateTimeImmutable $time): ?string
    {
        return $time === null ? null : Timestamp::format($time);
    }
}
