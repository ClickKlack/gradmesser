<?php

declare(strict_types=1);

namespace Gradmesser\Repository;

use DateTimeImmutable;
use Gradmesser\Database\Timestamp;
use PDO;

/**
 * Zugriff auf die Tabelle pairing_codes. Codes stehen nur als Hash darin.
 */
final class PairingCodeRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    public function insert(
        int $userId,
        string $codeHash,
        ?int $createdByDeviceId,
        DateTimeImmutable $now,
        DateTimeImmutable $expiresAt,
    ): void {
        $this->pdo->prepare(
            'INSERT INTO pairing_codes (user_id, code_hash, created_by_device_id, created_at, expires_at)
             VALUES (?, ?, ?, ?, ?)'
        )->execute([$userId, $codeHash, $createdByDeviceId, Timestamp::format($now), Timestamp::format($expiresAt)]);
    }

    /**
     * Macht den aktiven Code eines Benutzers ungültig: beim Ersetzen und beim Abbrechen.
     */
    public function invalidateActive(int $userId, DateTimeImmutable $now): void
    {
        $this->pdo->prepare(
            'UPDATE pairing_codes SET invalidated_at = ?
             WHERE user_id = ? AND used_at IS NULL AND invalidated_at IS NULL'
        )->execute([Timestamp::format($now), $userId]);
    }

    /**
     * Alle noch einlösbaren Codes. Es sind höchstens so viele wie Benutzer, weil
     * je Benutzer nur einer aktiv ist.
     *
     * @return list<array{id: int, user_id: int, code_hash: string}>
     */
    public function findRedeemable(DateTimeImmutable $now): array
    {
        $statement = $this->pdo->prepare(
            'SELECT id, user_id, code_hash FROM pairing_codes
             WHERE used_at IS NULL AND invalidated_at IS NULL AND expires_at > ? ORDER BY id'
        );
        $statement->execute([Timestamp::format($now)]);
        /** @var list<array{id: int, user_id: int, code_hash: string}> */
        return $statement->fetchAll();
    }

    /**
     * Löst den Code ein. Liefert false, wenn ihn eine parallele Anfrage schon benutzt hat.
     */
    public function markUsed(int $id, DateTimeImmutable $now): bool
    {
        $statement = $this->pdo->prepare(
            'UPDATE pairing_codes SET used_at = ? WHERE id = ? AND used_at IS NULL AND invalidated_at IS NULL'
        );
        $statement->execute([Timestamp::format($now), $id]);

        return $statement->rowCount() === 1;
    }
}
