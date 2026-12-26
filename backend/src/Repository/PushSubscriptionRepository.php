<?php

declare(strict_types=1);

namespace Gradmesser\Repository;

use DateTimeImmutable;
use Gradmesser\Auth\Role;
use Gradmesser\Database\Timestamp;
use Gradmesser\Push\PushSubscription;
use PDO;

/**
 * Push-Anmeldungen, höchstens eine je Gerät (SPEC 5.7).
 */
final class PushSubscriptionRepository
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Ersetzt die Anmeldung des Geräts. Dieselbe Adresse an einem anderen Gerät
     * wird entfernt: Der Browser wurde neu gekoppelt, die alte Zuordnung gilt nicht mehr.
     */
    public function save(
        int $deviceId,
        string $endpoint,
        string $publicKey,
        string $authToken,
        DateTimeImmutable $now,
    ): void {
        $this->pdo->prepare('DELETE FROM push_subscriptions WHERE device_id = ? OR endpoint = ?')
            ->execute([$deviceId, $endpoint]);
        $this->pdo->prepare(
            'INSERT INTO push_subscriptions (device_id, endpoint, keys, created_at) VALUES (?, ?, ?, ?)'
        )->execute([
            $deviceId,
            $endpoint,
            json_encode(['p256dh' => $publicKey, 'auth' => $authToken], JSON_THROW_ON_ERROR),
            Timestamp::format($now),
        ]);
    }

    public function findForDevice(int $deviceId): ?PushSubscription
    {
        $statement = $this->pdo->prepare(
            'SELECT id, device_id, endpoint, keys FROM push_subscriptions WHERE device_id = ?'
        );
        $statement->execute([$deviceId]);
        /** @var array{id: int, device_id: int, endpoint: string, keys: string}|false $row */
        $row = $statement->fetch();

        return $row === false ? null : self::toSubscription($row);
    }

    /**
     * Anmeldungen aktiver Geräte mit Rolle recorder: nur sie bekommen Erinnerungen.
     *
     * @return list<PushSubscription>
     */
    public function findForRecorders(DateTimeImmutable $now): array
    {
        $statement = $this->pdo->prepare(
            'SELECT p.id, p.device_id, p.endpoint, p.keys FROM push_subscriptions p
             JOIN devices d ON d.id = p.device_id
             JOIN users u ON u.id = d.user_id
             WHERE u.role = ? AND d.revoked_at IS NULL AND d.expires_at > ?
             ORDER BY p.device_id'
        );
        $statement->execute([Role::Recorder->value, Timestamp::format($now)]);
        $subscriptions = [];
        foreach ($statement->fetchAll() as $row) {
            /** @var array{id: int, device_id: int, endpoint: string, keys: string} $row */
            $subscriptions[] = self::toSubscription($row);
        }

        return $subscriptions;
    }

    public function deleteForDevice(int $deviceId): void
    {
        $this->pdo->prepare('DELETE FROM push_subscriptions WHERE device_id = ?')->execute([$deviceId]);
    }

    public function delete(int $id): void
    {
        $this->pdo->prepare('DELETE FROM push_subscriptions WHERE id = ?')->execute([$id]);
    }

    public function recordSuccess(int $id, DateTimeImmutable $now): void
    {
        $this->pdo->prepare('UPDATE push_subscriptions SET last_success_at = ? WHERE id = ?')
            ->execute([Timestamp::format($now), $id]);
    }

    /**
     * @param array{id: int, device_id: int, endpoint: string, keys: string} $row
     */
    private static function toSubscription(array $row): PushSubscription
    {
        /** @var array{p256dh: string, auth: string} $keys */
        $keys = json_decode($row['keys'], true, 512, JSON_THROW_ON_ERROR);

        return new PushSubscription(
            (int) $row['id'],
            (int) $row['device_id'],
            $row['endpoint'],
            $keys['p256dh'],
            $keys['auth'],
        );
    }
}
