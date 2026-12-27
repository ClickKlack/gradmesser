<?php

declare(strict_types=1);

namespace Gradmesser\Security;

use Symfony\Component\RateLimiter\LimiterInterface;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\StorageInterface;

/**
 * Begrenzt Fehlversuche bei Code und Passwort (SPEC 11): 5 je 15 Minuten und IP.
 * Für Codes gilt zusätzlich eine Grenze über alle IPs, weil ein Angreifer viele
 * Adressen haben kann und ein Code nur acht Ziffern hat.
 *
 * Gezählt werden nur Fehlversuche. Ein richtiger Code geht also durch, solange
 * die Grenze noch nicht erreicht ist.
 */
final class AttemptLimiter
{
    public const PAIRING = 'pairing';
    public const PASSWORD = 'password';
    public const DEPLOY = 'deploy';

    private const INTERVAL = '15 minutes';
    private const LIMIT_PER_IP = 5;
    private const PAIRING_LIMIT_GLOBAL = 30;
    private const GLOBAL_KEY = 'all';

    public function __construct(private readonly StorageInterface $storage)
    {
    }

    public function isBlocked(string $kind, string $ip): bool
    {
        foreach ($this->limiters($kind, $ip) as $limiter) {
            if ($limiter->consume(0)->getRemainingTokens() === 0) {
                return true;
            }
        }

        return false;
    }

    public function recordFailure(string $kind, string $ip): void
    {
        foreach ($this->limiters($kind, $ip) as $limiter) {
            $limiter->consume();
        }
    }

    /**
     * @return list<LimiterInterface>
     */
    private function limiters(string $kind, string $ip): array
    {
        // Gespeichert wird nur ein Hash der IP, keine personenbezogene Adresse.
        $limiters = [$this->factory($kind, self::LIMIT_PER_IP)->create(hash('sha256', $ip))];
        if ($kind === self::PAIRING) {
            $limiters[] = $this->factory($kind . '_global', self::PAIRING_LIMIT_GLOBAL)->create(self::GLOBAL_KEY);
        }

        return $limiters;
    }

    private function factory(string $id, int $limit): RateLimiterFactory
    {
        return new RateLimiterFactory(
            ['id' => $id, 'policy' => 'fixed_window', 'limit' => $limit, 'interval' => self::INTERVAL],
            $this->storage,
        );
    }
}
