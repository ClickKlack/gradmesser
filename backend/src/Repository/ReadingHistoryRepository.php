<?php

declare(strict_types=1);

namespace Gradmesser\Repository;

use Gradmesser\Clock\Clock;
use Gradmesser\Database\Timestamp;
use PDO;

/**
 * Jede Änderung einer Ablesung bleibt nachvollziehbar (SPEC 5.5).
 */
final class ReadingHistoryRepository
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly Clock $clock,
    ) {
    }

    /**
     * @param array<string, mixed>|null $oldValues NULL beim Anlegen
     * @param array<string, mixed> $newValues
     */
    public function recordUserChange(
        int $readingId,
        string $readingDate,
        ?array $oldValues,
        array $newValues,
        int $userId,
        int $deviceId,
    ): void {
        $this->pdo->prepare(
            "INSERT INTO reading_history (reading_id, reading_date, old_values, new_values, changed_at, actor,
                user_id, device_id)
             VALUES (?, ?, ?, ?, ?, 'user', ?, ?)"
        )->execute([
            $readingId,
            $readingDate,
            $oldValues === null ? null : json_encode($oldValues, JSON_THROW_ON_ERROR),
            json_encode($newValues, JSON_THROW_ON_ERROR),
            Timestamp::format($this->clock->now()),
            $userId,
            $deviceId,
        ]);
    }

    /**
     * Löschen hält den alten Stand fest. reading_id zeigt danach auf keine Zeile mehr.
     *
     * @param array<string, mixed> $oldValues
     */
    public function recordUserDeletion(
        int $readingId,
        string $readingDate,
        array $oldValues,
        int $userId,
        int $deviceId,
    ): void {
        $this->pdo->prepare(
            "INSERT INTO reading_history (reading_id, reading_date, old_values, new_values, changed_at, actor,
                user_id, device_id)
             VALUES (?, ?, ?, NULL, ?, 'user', ?, ?)"
        )->execute([
            $readingId,
            $readingDate,
            json_encode($oldValues, JSON_THROW_ON_ERROR),
            Timestamp::format($this->clock->now()),
            $userId,
            $deviceId,
        ]);
    }
}
