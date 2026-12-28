<?php

declare(strict_types=1);

namespace Gradmesser\Repository;

use Gradmesser\Database\Timestamp;
use DateTimeImmutable;
use PDO;

/**
 * Geprüfte Korrekturpläne (SPEC 13.8, Tabelle maintenance_plans).
 */
final class MaintenancePlanRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @param list<array<string, mixed>> $changes
     */
    public function store(
        string $hash,
        array $changes,
        string $reason,
        DateTimeImmutable $createdAt,
        DateTimeImmutable $expiresAt,
    ): void {
        $this->pdo->prepare(
            'INSERT INTO maintenance_plans (plan_hash, changes, reason, created_at, expires_at) VALUES (?, ?, ?, ?, ?)'
        )->execute([
            $hash,
            json_encode($changes, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            $reason,
            Timestamp::format($createdAt),
            Timestamp::format($expiresAt),
        ]);
    }

    /**
     * @return array{hash: string, changes: list<array<string, mixed>>, reason: string, expires_at: string,
     *     applied_at: ?string}|null
     */
    public function find(string $hash): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT plan_hash, changes, reason, expires_at, applied_at FROM maintenance_plans WHERE plan_hash = ?'
        );
        $statement->execute([$hash]);
        $row = $statement->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }
        /** @var list<array<string, mixed>> $changes */
        $changes = json_decode((string) $row['changes'], true, 512, JSON_THROW_ON_ERROR);

        return [
            'hash' => (string) $row['plan_hash'],
            'changes' => $changes,
            'reason' => (string) $row['reason'],
            'expires_at' => (string) $row['expires_at'],
            'applied_at' => is_string($row['applied_at']) ? $row['applied_at'] : null,
        ];
    }

    /**
     * Setzt applied_at nur, wenn der Plan noch nicht ausgeführt ist: So läuft er
     * auch bei zwei gleichzeitigen Aufrufen höchstens einmal.
     */
    public function markApplied(string $hash, DateTimeImmutable $at): bool
    {
        $statement = $this->pdo->prepare(
            'UPDATE maintenance_plans SET applied_at = ? WHERE plan_hash = ? AND applied_at IS NULL'
        );
        $statement->execute([Timestamp::format($at), $hash]);

        return $statement->rowCount() === 1;
    }
}
