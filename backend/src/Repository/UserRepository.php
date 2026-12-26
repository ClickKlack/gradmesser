<?php

declare(strict_types=1);

namespace Gradmesser\Repository;

use Gradmesser\Auth\Role;
use Gradmesser\Auth\User;
use Gradmesser\Clock\Clock;
use Gradmesser\Database\Timestamp;
use PDO;

/**
 * Zugriff auf die Tabelle users.
 */
final class UserRepository
{
    private const COLUMNS = 'id, display_name, role, password_hash';

    public function __construct(
        private readonly PDO $pdo,
        private readonly Clock $clock,
    ) {
    }

    public function insert(string $displayName, Role $role, ?string $passwordHash): User
    {
        $now = Timestamp::format($this->clock->now());
        $this->pdo->prepare(
            'INSERT INTO users (display_name, role, password_hash, created_at, updated_at) VALUES (?, ?, ?, ?, ?)'
        )->execute([$displayName, $role->value, $passwordHash, $now, $now]);

        return new User((int) $this->pdo->lastInsertId(), $displayName, $role, $passwordHash);
    }

    public function find(int $id): ?User
    {
        $statement = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM users WHERE id = ?');
        $statement->execute([$id]);
        $row = $statement->fetch();

        return is_array($row) ? self::toUser($row) : null;
    }

    /**
     * @return list<User>
     */
    public function findByRole(Role $role): array
    {
        $statement = $this->pdo->prepare('SELECT ' . self::COLUMNS . ' FROM users WHERE role = ? ORDER BY id');
        $statement->execute([$role->value]);

        return array_values(array_map(self::toUser(...), $statement->fetchAll()));
    }

    public function updatePasswordHash(int $id, string $passwordHash): void
    {
        $this->pdo->prepare('UPDATE users SET password_hash = ?, updated_at = ? WHERE id = ?')
            ->execute([$passwordHash, Timestamp::format($this->clock->now()), $id]);
    }

    /**
     * @param array<mixed> $row
     */
    private static function toUser(array $row): User
    {
        /** @var array{id: int, display_name: string, role: string, password_hash: ?string} $row */
        return new User($row['id'], $row['display_name'], Role::from($row['role']), $row['password_hash']);
    }
}
