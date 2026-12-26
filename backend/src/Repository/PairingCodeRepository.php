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

    /**
     * @return int Nummer des Codes
     */
    public function insert(
        int $userId,
        string $codeHash,
        ?int $createdByDeviceId,
        DateTimeImmutable $now,
        DateTimeImmutable $expiresAt,
    ): int {
        $this->pdo->prepare(
            'INSERT INTO pairing_codes (user_id, code_hash, created_by_device_id, created_at, expires_at)
             VALUES (?, ?, ?, ?, ?)'
        )->execute([$userId, $codeHash, $createdByDeviceId, Timestamp::format($now), Timestamp::format($expiresAt)]);

        return (int) $this->pdo->lastInsertId();
    }

    /**
     * Neuester Code eines Benutzers mit dem Namen des damit gekoppelten Geräts.
     *
     * @return array{id: int, expires_at: string, used_at: ?string, invalidated_at: ?string,
     *     device_label: ?string}|null
     */
    public function findLatest(int $userId): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT c.id, c.expires_at, c.used_at, c.invalidated_at, d.label AS device_label
             FROM pairing_codes c LEFT JOIN devices d ON d.id = c.used_by_device_id
             WHERE c.user_id = ? ORDER BY c.id DESC LIMIT 1'
        );
        $statement->execute([$userId]);
        $row = $statement->fetch();
        /** @var array{id: int, expires_at: string, used_at: ?string, invalidated_at: ?string,
         *     device_label: ?string}|false $row */
        return $row === false ? null : $row;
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
    public function markUsed(int $id, DateTimeImmutable $now, int $deviceId): bool
    {
        $statement = $this->pdo->prepare(
            'UPDATE pairing_codes SET used_at = ?, used_by_device_id = ?
             WHERE id = ? AND used_at IS NULL AND invalidated_at IS NULL'
        );
        $statement->execute([Timestamp::format($now), $deviceId, $id]);

        return $statement->rowCount() === 1;
    }

    /** Löscht Codes, die vor $before abgelaufen sind, egal ob benutzt oder nicht. */
    public function deleteExpiredBefore(DateTimeImmutable $before): int
    {
        $statement = $this->pdo->prepare('DELETE FROM pairing_codes WHERE expires_at < ?');
        $statement->execute([Timestamp::format($before)]);

        return $statement->rowCount();
    }
}
