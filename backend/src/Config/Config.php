<?php

declare(strict_types=1);

namespace Gradmesser\Config;

/**
 * Lesezugriff auf die Konfiguration außerhalb des Webroots.
 *
 * Pflichtwerte werden beim Laden geprüft, damit eine unvollständige Einrichtung
 * sofort auffällt und nicht erst bei der ersten Anfrage, die den Wert braucht.
 * Ersatzwerte für Umgebungsangaben gibt es bewusst nicht.
 */
final class Config
{
    /** Schlüssel, ohne die die Anwendung nicht starten darf. */
    public const REQUIRED_KEYS = ['log_path'];

    /**
     * @param array<string, mixed> $values
     */
    private function __construct(private readonly array $values)
    {
    }

    public static function fromFile(string $path): self
    {
        if (!is_file($path) || !is_readable($path)) {
            throw new ConfigException(
                'Die Konfigurationsdatei fehlt. Vorlage: config.example.php'
            );
        }

        $values = require $path;
        if (!is_array($values)) {
            throw new ConfigException('Die Konfigurationsdatei muss ein Array zurückgeben.');
        }

        return self::fromArray($values);
    }

    /**
     * @param array<mixed> $values
     */
    public static function fromArray(array $values): self
    {
        $missing = [];
        foreach (self::REQUIRED_KEYS as $key) {
            if (!isset($values[$key]) || !is_string($values[$key]) || trim($values[$key]) === '') {
                $missing[] = $key;
            }
        }
        if ($missing !== []) {
            throw new ConfigException(
                'In der Konfiguration fehlen Pflichtwerte: ' . implode(', ', $missing)
            );
        }

        /** @var array<string, mixed> $values */
        return new self($values);
    }

    public function logPath(): string
    {
        return $this->requiredString('log_path');
    }

    /**
     * Adresse des öffentlichen Repositorys oder null, wenn kein Verweis erscheinen soll.
     */
    public function repositoryUrl(): ?string
    {
        $value = $this->values['repository_url'] ?? null;
        if (!is_string($value) || trim($value) === '') {
            return null;
        }

        return $value;
    }

    private function requiredString(string $key): string
    {
        $value = $this->values[$key];
        assert(is_string($value));

        return $value;
    }
}
