<?php

declare(strict_types=1);

namespace Gradmesser\Repository;

use DateTimeImmutable;
use DateTimeZone;
use Gradmesser\Auth\Device;
use Gradmesser\Database\Timestamp;
use PDO;

/**
 * Zugriff auf die Tabelle devices.
 */
final class DeviceRepository
{
    private const COLUMNS = 'id, user_id, label, created_at, last_used_at, expires_at, revoked_at';

    public function __construct(private readonly PDO $pdo)
    {
    }

    public function insert(
        int $userId,
        string $tokenHash,
        string $label,
        DateTimeImmutable $now,
        DateTimeImmutable $expiresAt,
    ): Device {
        $this->pdo->prepare(
            'INSERT INTO devices (user_id, token_hash, label, created_at, last_used_at, expires_at)
             VALUES (?, ?, ?, ?, ?, ?)'
        )->execute([
            $userId,
            $tokenHash,
            $label,
            Timestamp::format($now),
            Timestamp::format($now),
            Timestamp::format($expiresAt),
        ]);

        return new Device((int) $this->pdo->lastInsertId(), $userId, $label, $now, $now, $expiresAt, null);
    }

    public function findByTokenHash(string $tokenHash): ?Device
    {
        $statement = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM devices WHERE token_hash = ?');
        $statement->execute([$tokenHash]);
        $row = $statement->fetch();

        return is_array($row) ? self::toDevice($row) : null;
    }

    public function find(int $id): ?Device
    {
        $statement = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM devices WHERE id = ?');
        $statement->execute([$id]);
        $row = $statement->fetch();

        return is_array($row) ? self::toDevice($row) : null;
    }

    /**
     * Aktive Geräte, die zuletzt genutzten zuerst. Ohne $userId die aller Benutzer.
     *
     * @return list<Device>
     */
    public function findActive(?int $userId, DateTimeImmutable $now): array
    {
        $sql = 'SELECT ' . self::COLUMNS . ' FROM devices WHERE revoked_at IS NULL AND expires_at > ?';
        $parameters = [Timestamp::format($now)];
        if ($userId !== null) {
            $sql .= ' AND user_id = ?';
            $parameters[] = $userId;
        }
        $statement = $this->pdo->prepare($sql . ' ORDER BY last_used_at DESC, id DESC');
        $statement->execute($parameters);

        return array_values(array_map(self::toDevice(...), $statement->fetchAll()));
    }

    public function rename(int $id, string $label): void
    {
        $this->pdo->prepare('UPDATE devices SET label = ? WHERE id = ?')->execute([$label, $id]);
    }

    public function countActive(int $userId, DateTimeImmutable $now): int
    {
        $statement = $this->pdo->prepare(
            'SELECT COUNT(*) FROM devices WHERE user_id = ? AND revoked_at IS NULL AND expires_at > ?'
        );
        $statement->execute([$userId, Timestamp::format($now)]);

        return (int) $statement->fetchColumn();
    }

    /**
     * Vermerkt die Nutzung und verlängert die Kopplung (SPEC 11: 400 Tage ab letzter Nutzung).
     */
    public function touch(int $id, DateTimeImmutable $now, DateTimeImmutable $expiresAt): void
    {
        $this->pdo->prepare('UPDATE devices SET last_used_at = ?, expires_at = ? WHERE id = ?')
            ->execute([Timestamp::format($now), Timestamp::format($expiresAt), $id]);
    }

    public function revoke(int $id, DateTimeImmutable $now): void
    {
        $this->pdo->prepare('UPDATE devices SET revoked_at = ? WHERE id = ? AND revoked_at IS NULL')
            ->execute([Timestamp::format($now), $id]);
    }

    /**
     * @param array<mixed> $row
     */
    private static function toDevice(array $row): Device
    {
        /** @var array{id: int, user_id: int, label: string, created_at: string, last_used_at: ?string,
         *     expires_at: string, revoked_at: ?string} $row */
        return new Device(
            $row['id'],
            $row['user_id'],
            $row['label'],
            self::time($row['created_at']),
            $row['last_used_at'] === null ? null : self::time($row['last_used_at']),
            self::time($row['expires_at']),
            $row['revoked_at'] === null ? null : self::time($row['revoked_at']),
        );
    }

    private static function time(string $value): DateTimeImmutable
    {
        return new DateTimeImmutable($value, new DateTimeZone('UTC'));
    }
}
