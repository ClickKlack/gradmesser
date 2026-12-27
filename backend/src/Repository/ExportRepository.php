<?php

declare(strict_types=1);

namespace Gradmesser\Repository;

use JsonException;
use PDO;

/**
 * Liest die Fachdaten für den vollständigen JSON-Export (SPEC 8). Zugänge wie
 * Passwörter, Gerätetokens, Push-Anmeldungen und Kopplungscodes gehören nicht dazu.
 */
final class ExportRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function readings(): array
    {
        $statement = $this->pdo->prepare(
            'SELECT reading_date, year, month, slot, reading_time, read_on, current_tenths, min_tenths, max_tenths,
                note, source, version, created_at, updated_at
             FROM readings ORDER BY reading_date'
        );
        $statement->execute();

        return array_values(array_map(static fn (array $row): array => [
            'reading_date' => $row['reading_date'],
            'year' => (int) $row['year'],
            'month' => (int) $row['month'],
            'slot' => (int) $row['slot'],
            'reading_time' => $row['reading_time'],
            'read_on' => $row['read_on'],
            'current_tenths' => self::nullableInt($row['current_tenths']),
            'min_tenths' => self::nullableInt($row['min_tenths']),
            'max_tenths' => self::nullableInt($row['max_tenths']),
            'note' => $row['note'],
            'source' => $row['source'],
            'version' => (int) $row['version'],
            'created_at' => $row['created_at'],
            'updated_at' => $row['updated_at'],
        ], $statement->fetchAll(PDO::FETCH_ASSOC)));
    }

    /**
     * Verlauf aller Änderungen; die gespeicherten JSON-Werte kommen als Objekte mit.
     *
     * @return list<array<string, mixed>>
     * @throws JsonException
     */
    public function history(): array
    {
        $statement = $this->pdo->prepare(
            'SELECT reading_date, old_values, new_values, changed_at, actor, user_id, device_id, reason
             FROM reading_history ORDER BY id'
        );
        $statement->execute();

        return array_values(array_map(static fn (array $row): array => [
            'reading_date' => $row['reading_date'],
            'old_values' => self::decoded($row['old_values']),
            'new_values' => self::decoded($row['new_values']),
            'changed_at' => $row['changed_at'],
            'actor' => $row['actor'],
            'user_id' => self::nullableInt($row['user_id']),
            'device_id' => self::nullableInt($row['device_id']),
            'reason' => $row['reason'],
        ], $statement->fetchAll(PDO::FETCH_ASSOC)));
    }

    /**
     * @return array<string, string> Schlüssel => gespeicherter Wert
     */
    public function settings(): array
    {
        $statement = $this->pdo->prepare('SELECT key, value FROM settings ORDER BY key');
        $statement->execute();

        /** @var array<string, string> */
        return $statement->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    private static function nullableInt(mixed $value): ?int
    {
        return $value === null ? null : (int) $value;
    }

    /** @throws JsonException */
    private static function decoded(mixed $value): mixed
    {
        return is_string($value) ? json_decode($value, true, 512, JSON_THROW_ON_ERROR) : null;
    }
}
