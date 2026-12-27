<?php

declare(strict_types=1);

namespace Gradmesser\Repository;

use DateTimeImmutable;
use Gradmesser\Database\Timestamp;
use PDO;

/**
 * Jede Erinnerung nur einmal je Stichtag, Art und Gerät (SPEC 5.7).
 */
final class ReminderRepository
{
    public const SENT = 'sent';
    public const FAILED = 'failed';

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function status(string $readingDate, string $kind, int $deviceId): ?string
    {
        $statement = $this->pdo->prepare(
            'SELECT status FROM reminders WHERE reading_date = ? AND kind = ? AND device_id = ?'
        );
        $statement->execute([$readingDate, $kind, $deviceId]);
        $status = $statement->fetchColumn();

        return is_string($status) ? $status : null;
    }

    public function record(
        string $readingDate,
        string $kind,
        int $deviceId,
        string $status,
        DateTimeImmutable $now,
    ): void {
        $this->pdo->prepare(
            'INSERT INTO reminders (reading_date, kind, device_id, status, created_at, updated_at)
             VALUES (:date, :kind, :device, :status, :now, :now)
             ON CONFLICT (reading_date, kind, device_id)
             DO UPDATE SET status = excluded.status, updated_at = excluded.updated_at'
        )->execute([
            'date' => $readingDate,
            'kind' => $kind,
            'device' => $deviceId,
            'status' => $status,
            'now' => Timestamp::format($now),
        ]);
    }
}
