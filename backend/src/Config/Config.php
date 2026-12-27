<?php

declare(strict_types=1);

namespace Gradmesser\Config;

use Gradmesser\Database\ConnectionFactory;
use Gradmesser\Mail\MailSettings;
use Gradmesser\Push\PushSettings;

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
    /** Ist mail_host gesetzt, sind alle diese Schlüssel Pflicht. */
    public const MAIL_KEYS = [
        'mail_host', 'mail_port', 'mail_encryption', 'mail_username', 'mail_password', 'mail_from', 'admin_email',
    ];

    /** Ist vapid_public_key gesetzt, sind alle diese Schlüssel Pflicht. */
    public const PUSH_KEYS = ['vapid_public_key', 'vapid_private_key', 'vapid_subject'];

    private ?MailSettings $mailSettings = null;
    private ?PushSettings $pushSettings = null;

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

        self::assertDeployTokenHash($values['deploy_token_hash'] ?? null);

        /** @var array<string, mixed> $values */
        $config = new self($values);
        $config->mailSettings = self::parseMailSettings($values);
        $config->pushSettings = self::parsePushSettings($values);

        return $config;
    }

    /**
     * VAPID-Schlüssel oder null, wenn Push nicht eingerichtet ist.
     */
    public function pushSettings(): ?PushSettings
    {
        return $this->pushSettings;
    }

    /**
     * @param array<string, mixed> $values
     */
    private static function parsePushSettings(array $values): ?PushSettings
    {
        $text = static fn (string $key): string => isset($values[$key]) && is_string($values[$key])
            ? trim($values[$key]) : '';
        if ($text('vapid_public_key') === '') {
            return null;
        }
        // Öffentlicher Schlüssel: P-256-Punkt mit 65 Byte, privater: 32 Byte, beides Base64url.
        $length = static fn (string $key): int => preg_match('/^[A-Za-z0-9_-]+$/', $text($key)) === 1
            ? strlen((string) base64_decode(strtr($text($key), '-_', '+/'), true)) : 0;
        $invalid = [];
        if ($length('vapid_public_key') !== 65) {
            $invalid[] = 'vapid_public_key';
        }
        if ($length('vapid_private_key') !== 32) {
            $invalid[] = 'vapid_private_key';
        }
        if (preg_match('#^(mailto:[^@\s]+@[^@\s]+|https://\S+)$#', $text('vapid_subject')) !== 1) {
            $invalid[] = 'vapid_subject';
        }
        if ($invalid !== []) {
            throw new ConfigException('Push ist unvollständig oder ungültig eingerichtet: ' . implode(', ', $invalid));
        }

        return new PushSettings($text('vapid_public_key'), $text('vapid_private_key'), $text('vapid_subject'));
    }

    /**
     * SMTP-Zugang oder null, wenn der Mailversand nicht eingerichtet ist.
     */
    public function mailSettings(): ?MailSettings
    {
        return $this->mailSettings;
    }

    /**
     * Ein halb eingerichteter Mailversand fällt beim Start auf, nicht erst beim
     * ersten Versand Tage später.
     *
     * @param array<string, mixed> $values
     */
    private static function parseMailSettings(array $values): ?MailSettings
    {
        $text = static fn (string $key): ?string => isset($values[$key]) && is_string($values[$key])
            && trim($values[$key]) !== '' ? trim($values[$key]) : null;
        if ($text('mail_host') === null) {
            return null;
        }
        $port = $values['mail_port'] ?? null;
        $encryption = $text('mail_encryption');
        $local = MailSettings::isLoopback((string) $text('mail_host'));
        $encryptions = $local
            ? [...MailSettings::ENCRYPTIONS, MailSettings::NO_ENCRYPTION]
            : MailSettings::ENCRYPTIONS;
        // Das Passwort wird nicht gekürzt: Leerzeichen am Rand können dazugehören.
        $rawPassword = $values['mail_password'] ?? null;
        $password = is_string($rawPassword) ? $rawPassword : null;
        // Ein lokaler Mailfänger braucht keine Anmeldung, dann aber weder Benutzer noch Passwort.
        $withoutLogin = $local && $text('mail_username') === null && ($password ?? '') === '';
        $missing = [];
        foreach (self::MAIL_KEYS as $key) {
            $valid = match ($key) {
                'mail_port' => is_int($port) && $port > 0 && $port <= 65535,
                'mail_encryption' => in_array($encryption, $encryptions, true),
                'mail_from', 'admin_email' => filter_var($text($key), FILTER_VALIDATE_EMAIL) !== false,
                'mail_password' => $withoutLogin || ($password !== null && $password !== ''),
                'mail_username' => $withoutLogin || $text($key) !== null,
                default => $text($key) !== null,
            };
            if (!$valid) {
                $missing[] = $key;
            }
        }
        if ($missing !== [] || !is_int($port) || $encryption === null) {
            throw new ConfigException(
                'Der Mailversand ist unvollständig oder ungültig eingerichtet: ' . implode(', ', $missing)
            );
        }
        return new MailSettings(
            (string) $text('mail_host'),
            $port,
            $encryption,
            (string) $text('mail_username'),
            $password ?? '',
            (string) $text('mail_from'),
            (string) $text('admin_email'),
        );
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
     * SHA-256 des Deployschlüssels oder null, wenn das Deployskript den Server nicht
     * steuern darf (SPEC 13.7). Der Schlüssel selbst liegt nur in local/deploy.env.
     */
    public function deployTokenHash(): ?string
    {
        return $this->optionalString('deploy_token_hash');
    }

    /** Ein falsch kopierter Hash soll beim Start auffallen, nicht erst beim Deployment. */
    private static function assertDeployTokenHash(mixed $value): void
    {
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return;
        }
        if (!is_string($value) || preg_match('/^[0-9a-f]{64}$/', trim($value)) !== 1) {
            throw new ConfigException(
                'deploy_token_hash muss der SHA-256-Hash aus bin/generate-deploy-token sein (64 Zeichen 0-9, a-f).'
            );
        }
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
