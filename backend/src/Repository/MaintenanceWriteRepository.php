<?php

declare(strict_types=1);

namespace Gradmesser\Repository;

use Gradmesser\Calendar\ReadingDate;
use Gradmesser\Clock\Clock;
use Gradmesser\Database\Timestamp;
use PDO;

/**
 * Schreibzugriffe von bin/prod-write (SPEC 13.8). Jede Änderung prüft die Version,
 * damit nichts überschrieben wird, was sich seit dem Plan geändert hat.
 */
final class MaintenanceWriteRepository
{
    public const READING_FIELDS = ['current_tenths', 'min_tenths', 'max_tenths', 'read_on', 'reading_time', 'note'];

    public function __construct(
        private readonly PDO $pdo,
        private readonly Clock $clock,
    ) {
    }

    /**
     * In der App erfasst gilt auch eine Korrektur der Wartung: Ein erneuter Import
     * überschreibt sie nicht (SPEC 10.2).
     *
     * @param array<string, mixed> $values Felder aus READING_FIELDS
     */
    public function insertReading(ReadingDate $date, array $values): int
    {
        $now = Timestamp::format($this->clock->now());
        $this->pdo->prepare(
            "INSERT INTO readings (reading_date, year, month, slot, current_tenths, min_tenths, max_tenths, read_on,
                reading_time, note, source, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'app', ?, ?)"
        )->execute([
            $date->toDateString(),
            $date->year,
            $date->month,
            $date->slot,
            ...self::ordered($values),
            $now,
            $now,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * @param array<string, mixed> $values Felder aus READING_FIELDS
     */
    public function updateReading(int $id, int $expectedVersion, array $values): bool
    {
        $statement = $this->pdo->prepare(
            'UPDATE readings SET current_tenths = ?, min_tenths = ?, max_tenths = ?, read_on = ?, reading_time = ?,
                note = ?, version = version + 1, updated_at = ?
             WHERE id = ? AND version = ?'
        );
        $statement->execute([
            ...self::ordered($values),
            Timestamp::format($this->clock->now()),
            $id,
            $expectedVersion,
        ]);

        return $statement->rowCount() === 1;
    }

    public function deleteReading(int $id, int $expectedVersion): bool
    {
        $statement = $this->pdo->prepare('DELETE FROM readings WHERE id = ? AND version = ?');
        $statement->execute([$id, $expectedVersion]);

        return $statement->rowCount() === 1;
    }

    /**
     * @param array<string, mixed>|null $oldValues NULL beim Anlegen
     * @param array<string, mixed>|null $newValues NULL beim Löschen
     */
    public function recordHistory(
        int $readingId,
        string $readingDate,
        ?array $oldValues,
        ?array $newValues,
        string $reason,
    ): void {
        $this->pdo->prepare(
            "INSERT INTO reading_history (reading_id, reading_date, old_values, new_values, changed_at, actor, reason)
             VALUES (?, ?, ?, ?, ?, 'maintenance', ?)"
        )->execute([
            $readingId,
            $readingDate,
            $oldValues === null ? null : json_encode($oldValues, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            $newValues === null ? null : json_encode($newValues, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            Timestamp::format($this->clock->now()),
            $reason,
        ]);
    }

    /** Ohne Eintrag gilt wieder der Standardwert der Einstellung. */
    public function deleteSetting(string $key): void
    {
        $this->pdo->prepare('DELETE FROM settings WHERE key = ?')->execute([$key]);
    }

    /**
     * @param array<string, mixed> $values
     * @return list<mixed>
     */
    private static function ordered(array $values): array
    {
        return array_map(static fn (string $field): mixed => $values[$field] ?? null, self::READING_FIELDS);
    }
}
