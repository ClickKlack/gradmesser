<?php

declare(strict_types=1);

namespace Gradmesser\Config;

use Gradmesser\Database\ConnectionFactory;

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
    public const REQUIRED_KEYS = ['log_path', 'database_path'];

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

    public function databasePath(): string
    {
        return $this->requiredString('database_path');
    }

    /**
     * Ohne Angabe gilt DELETE (SPEC 3.2). Die Prüfung der Werte übernimmt ConnectionFactory.
     */
    public function databaseJournalMode(): string
    {
        $value = $this->values['database_journal_mode'] ?? null;

        return is_string($value) && trim($value) !== '' ? $value : ConnectionFactory::DEFAULT_JOURNAL_MODE;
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

    /**
     * Ordner für die täglichen Sicherungen oder null, wenn er nicht eingerichtet
     * ist. Dann meldet die Sicherung im Admin-Bereich einen Fehler.
     */
    public function backupPath(): ?string
    {
        return $this->optionalString('backup_path');
    }

    /**
     * Geheimer Schlüssel für den Aufruf des Crons per URL oder null, wenn nur die
     * Kommandozeile erlaubt ist.
     */
    public function cronToken(): ?string
    {
        return $this->optionalString('cron_token');
    }

    /**
     * Untertitel unter „Gradmesser“ im App-Kopf oder null für den Standardtext.
     * Steht in der Konfiguration, weil er persönliche Angaben enthalten darf.
     */
    public function subtitle(): ?string
    {
        $value = $this->values['subtitle'] ?? null;
        if (!is_string($value) || trim($value) === '') {
            return null;
        }

        return trim($value);
    }

    /**
     * Cookies nur über HTTPS (SPEC 11). Abschalten nur zum Testen am Handy über
     * HTTP im eigenen WLAN; ein anderer Wert als false gilt als true.
     */
    public function secureCookies(): bool
    {
        return ($this->values['secure_cookies'] ?? true) !== false;
    }

    private function optionalString(string $key): ?string
    {
        $value = $this->values[$key] ?? null;

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    private function requiredString(string $key): string
    {
        $value = $this->values[$key];
        assert(is_string($value));

        return $value;
    }
}
