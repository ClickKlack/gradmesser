<?php

declare(strict_types=1);

namespace Gradmesser\Repository;

use Gradmesser\Clock\Clock;
use Gradmesser\Database\Timestamp;
use PDO;

/**
 * Merkt sich das Ergebnis jedes Vorgangs je client_uuid, damit eine wiederholte
 * Übertragung keinen zweiten Eintrag erzeugt (SPEC 5.6).
 */
final class SyncOperationRepository
{
    public function __construct(
        private readonly PDO $pdo,
        private readonly Clock $clock,
    ) {
    }

    /**
     * @return array<mixed>|null
     */
    public function findResult(string $clientUuid): ?array
    {
        $statement = $this->pdo->prepare('SELECT result FROM sync_operations WHERE client_uuid = ?');
        $statement->execute([$clientUuid]);
        $result = $statement->fetchColumn();
        if (!is_string($result)) {
            return null;
        }
        $decoded = json_decode($result, true, 512, JSON_THROW_ON_ERROR);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * @param array<mixed> $result
     */
    public function store(string $clientUuid, int $deviceId, array $result): void
    {
        $this->pdo->prepare(
            'INSERT INTO sync_operations (client_uuid, device_id, result, created_at) VALUES (?, ?, ?, ?)'
        )->execute([
            $clientUuid,
            $deviceId,
            json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            Timestamp::format($this->clock->now()),
        ]);
    }
}
