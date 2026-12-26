<?php

declare(strict_types=1);

namespace Gradmesser\Repository;

use DateTimeImmutable;
use Gradmesser\Database\Timestamp;
use Gradmesser\Scheduling\DailySchedule;
use Gradmesser\Scheduling\TaskState;
use PDO;

/**
 * Stand der geplanten Aufgaben und die Sperre gegen parallele Cronläufe (SPEC 9a).
 */
final class ScheduledTaskRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function find(string $name): TaskState
    {
        $statement = $this->pdo->prepare(
            'SELECT name, last_started_at, last_success_at, last_failure_at, failures_today, last_error
             FROM scheduled_tasks WHERE name = ?'
        );
        $statement->execute([$name]);
        /** @var array{name: string, last_started_at: ?string, last_success_at: ?string,
         *     last_failure_at: ?string, failures_today: int, last_error: ?string}|false $row */
        $row = $statement->fetch();

        return $row === false ? TaskState::never($name) : self::state($row);
    }

    /**
     * @return list<TaskState>
     */
    public function all(): array
    {
        $statement = $this->pdo->query(
            'SELECT name, last_started_at, last_success_at, last_failure_at, failures_today, last_error
             FROM scheduled_tasks ORDER BY name'
        );
        $states = [];
        foreach ($statement === false ? [] : $statement->fetchAll() as $row) {
            /** @var array{name: string, last_started_at: ?string, last_success_at: ?string,
             *     last_failure_at: ?string, failures_today: int, last_error: ?string} $row */
            $states[] = self::state($row);
        }

        return $states;
    }

    public function recordStart(string $name, DateTimeImmutable $now): void
    {
        $this->pdo->prepare(
            'INSERT INTO scheduled_tasks (name, last_started_at) VALUES (:name, :now)
             ON CONFLICT (name) DO UPDATE SET last_started_at = excluded.last_started_at'
        )->execute(['name' => $name, 'now' => Timestamp::format($now)]);
    }

    public function recordSuccess(string $name, DateTimeImmutable $now): void
    {
        $this->pdo->prepare(
            'UPDATE scheduled_tasks SET last_success_at = :now, last_error = NULL WHERE name = :name'
        )->execute(['name' => $name, 'now' => Timestamp::format($now)]);
    }

    /** Zählt Fehlschläge je Tag; am nächsten Tag beginnt die Zählung neu. */
    public function recordFailure(string $name, DateTimeImmutable $now, string $error): void
    {
        $state = $this->find($name);
        $failures = DailySchedule::failuresOn($state, DailySchedule::localDate($now)) + 1;
        $this->pdo->prepare(
            'UPDATE scheduled_tasks SET last_failure_at = :now, failures_today = :failures, last_error = :error
             WHERE name = :name'
        )->execute([
            'name' => $name,
            'now' => Timestamp::format($now),
            'failures' => $failures,
            'error' => mb_substr($error, 0, 500),
        ]);
    }

    /**
     * Nimmt die Sperre bis $until, wenn sie frei oder verfallen ist. In einer
     * Transaktion, damit zwei gleichzeitige Läufe sie nicht beide bekommen.
     */
    public function acquireLock(DateTimeImmutable $now, DateTimeImmutable $until): bool
    {
        $this->pdo->exec('BEGIN IMMEDIATE');
        try {
            $statement = $this->pdo->query('SELECT locked_until FROM cron_lock WHERE id = 1');
            $current = $statement === false ? false : $statement->fetchColumn();
            if (is_string($current) && $current > Timestamp::format($now)) {
                $this->pdo->exec('ROLLBACK');

                return false;
            }
            $this->pdo->prepare(
                'INSERT INTO cron_lock (id, locked_until) VALUES (1, :until)
                 ON CONFLICT (id) DO UPDATE SET locked_until = excluded.locked_until'
            )->execute(['until' => Timestamp::format($until)]);
            $this->pdo->exec('COMMIT');

            return true;
        } catch (\Throwable $exception) {
            $this->pdo->exec('ROLLBACK');
            throw $exception;
        }
    }

    public function releaseLock(): void
    {
        $this->pdo->exec('DELETE FROM cron_lock');
    }

    /**
     * @param array{name: string, last_started_at: ?string, last_success_at: ?string,
     *     last_failure_at: ?string, failures_today: int, last_error: ?string} $row
     */
    private static function state(array $row): TaskState
    {
        $time = static fn (?string $v): ?DateTimeImmutable => $v === null ? null : new DateTimeImmutable($v);

        return new TaskState(
            $row['name'],
            $time($row['last_started_at']),
            $time($row['last_success_at']),
            $time($row['last_failure_at']),
            (int) $row['failures_today'],
            $row['last_error'],
        );
    }
}
