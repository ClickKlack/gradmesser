<?php

declare(strict_types=1);

namespace Gradmesser\Repository;

use PDO;

/**
 * Lesende Abfragen für bin/prod-read (SPEC 13.8). Die Spalten sind einzeln
 * genannt: Tokens, Hashes und Push-Schlüssel stehen in anderen Tabellen und
 * kommen hier nie vor, auch nicht, wenn eine Tabelle später Spalten dazubekommt.
 */
final class MaintenanceReadRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function readings(?string $from, ?string $to, int $limit): array
    {
        return $this->rows(
            'SELECT id, reading_date, read_on, reading_time, current_tenths, min_tenths, max_tenths, note,
                    source, version, created_at, updated_at
             FROM readings WHERE ' . self::range('reading_date') . ' ORDER BY reading_date DESC LIMIT :limit',
            $from,
            $to,
            $limit,
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function history(?string $from, ?string $to, int $limit): array
    {
        return $this->rows(
            'SELECT id, reading_id, reading_date, changed_at, actor, user_id, device_id, reason, old_values, new_values
             FROM reading_history WHERE ' . self::range('substr(changed_at, 1, 10)') . ' ORDER BY id DESC LIMIT :limit',
            $from,
            $to,
            $limit,
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function deliveries(?string $from, ?string $to, int $limit): array
    {
        return $this->rows(
            'SELECT id, year, month, recipient, status, attempts, last_error, sent_at, created_at, updated_at
             FROM report_deliveries WHERE ' . self::range('substr(created_at, 1, 10)')
                . ' ORDER BY id DESC LIMIT :limit',
            $from,
            $to,
            $limit,
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function reminders(?string $from, ?string $to, int $limit): array
    {
        return $this->rows(
            'SELECT id, reading_date, kind, device_id, status, created_at, updated_at
             FROM reminders WHERE ' . self::range('reading_date') . ' ORDER BY id DESC LIMIT :limit',
            $from,
            $to,
            $limit,
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function tasks(): array
    {
        return $this->all(
            'SELECT name, last_started_at, last_success_at, last_failure_at, failures_today, last_error
             FROM scheduled_tasks ORDER BY name'
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function settings(): array
    {
        return $this->all('SELECT key, value, updated_at FROM settings ORDER BY key');
    }

    /**
     * @return array{count: int, first: ?string, last: ?string}
     */
    public function readingSummary(): array
    {
        $row = $this->all(
            'SELECT COUNT(*) AS count, MIN(reading_date) AS first, MAX(reading_date) AS last FROM readings'
        )[0];

        return [
            'count' => (int) $row['count'],
            'first' => is_string($row['first']) ? $row['first'] : null,
            'last' => is_string($row['last']) ? $row['last'] : null,
        ];
    }

    private static function range(string $column): string
    {
        return "(:from IS NULL OR {$column} >= :from) AND (:to IS NULL OR {$column} <= :to)";
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rows(string $sql, ?string $from, ?string $to, int $limit): array
    {
        $statement = $this->pdo->prepare($sql);
        $statement->bindValue(':from', $from, $from === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $statement->bindValue(':to', $to, $to === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $statement->bindValue(':limit', $limit, PDO::PARAM_INT);
        $statement->execute();

        /** @var list<array<string, mixed>> */
        return $statement->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function all(string $sql): array
    {
        $statement = $this->pdo->query($sql);

        /** @var list<array<string, mixed>> */
        return $statement === false ? [] : $statement->fetchAll(PDO::FETCH_ASSOC);
    }
}
