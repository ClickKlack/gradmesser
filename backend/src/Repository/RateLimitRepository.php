<?php

declare(strict_types=1);

namespace Gradmesser\Repository;

use DateTimeImmutable;
use Gradmesser\Clock\Clock;
use PDO;
use Symfony\Component\RateLimiter\LimiterStateInterface;
use Symfony\Component\RateLimiter\Policy\Window;
use Symfony\Component\RateLimiter\Storage\StorageInterface;

/**
 * Speicher für symfony/rate-limiter in der Tabelle rate_limits.
 *
 * Beim Lesen sind nur die Zustandsklassen der Bibliothek erlaubt, damit aus der
 * Datenbank nie beliebige Objekte entstehen.
 */
final class RateLimitRepository implements StorageInterface
{
    private const ALLOWED_CLASSES = [Window::class];

    public function __construct(
        private readonly PDO $pdo,
        private readonly Clock $clock,
    ) {
    }

    public function save(LimiterStateInterface $limiterState): void
    {
        $this->pdo->prepare(
            'INSERT INTO rate_limits (id, state, expires_at) VALUES (?, ?, ?)
             ON CONFLICT (id) DO UPDATE SET state = excluded.state, expires_at = excluded.expires_at'
        )->execute([
            $limiterState->getId(),
            base64_encode(serialize($limiterState)),
            $this->now() + ($limiterState->getExpirationTime() ?? 0),
        ]);
    }

    public function fetch(string $limiterStateId): ?LimiterStateInterface
    {
        // Abgelaufene Zustände räumt jeder Lesezugriff mit weg; die Tabelle bleibt so klein.
        $this->pdo->prepare('DELETE FROM rate_limits WHERE expires_at <= ?')->execute([$this->now()]);
        $statement = $this->pdo->prepare('SELECT state FROM rate_limits WHERE id = ?');
        $statement->execute([$limiterStateId]);
        $state = $statement->fetchColumn();
        if (!is_string($state)) {
            return null;
        }
        $decoded = base64_decode($state, true);
        // Beschädigter Inhalt soll nur den Zähler zurücksetzen, nicht die Anmeldung mit einer Warnung abbrechen.
        $object = $decoded === false
            ? false
            : @unserialize($decoded, ['allowed_classes' => self::ALLOWED_CLASSES]);

        return $object instanceof LimiterStateInterface ? $object : null;
    }

    public function delete(string $limiterStateId): void
    {
        $this->pdo->prepare('DELETE FROM rate_limits WHERE id = ?')->execute([$limiterStateId]);
    }

    /** Entfernt abgelaufene Zähler; die Bibliothek räumt sie selbst nicht auf. */
    public function deleteExpired(DateTimeImmutable $now): int
    {
        $statement = $this->pdo->prepare('DELETE FROM rate_limits WHERE expires_at < ?');
        $statement->execute([(float) $now->format('U.u')]);

        return $statement->rowCount();
    }

    private function now(): float
    {
        return (float) $this->clock->now()->format('U.u');
    }
}
