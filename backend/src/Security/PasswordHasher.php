<?php

declare(strict_types=1);

namespace Gradmesser\Security;

/**
 * Hash für Passwörter und Kopplungscodes mit password_hash().
 *
 * Die Optionen sind nur für Tests änderbar: Mit den Standardkosten würde jeder
 * Test, der einen Code erzeugt, spürbar warten.
 */
final class PasswordHasher
{
    /**
     * @param array<string, int> $options
     */
    public function __construct(private readonly array $options = [])
    {
    }

    public function hash(string $secret): string
    {
        return password_hash($secret, PASSWORD_DEFAULT, $this->options);
    }

    public function verify(string $secret, string $hash): bool
    {
        return password_verify($secret, $hash);
    }

    public function needsRehash(string $hash): bool
    {
        return password_needs_rehash($hash, PASSWORD_DEFAULT, $this->options);
    }
}
