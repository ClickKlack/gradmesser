<?php

declare(strict_types=1);

namespace Gradmesser\Mail;

/**
 * SMTP-Zugang und Admin-Adresse aus der Konfiguration (SPEC 3.2: PHPMailer über SMTP mit TLS).
 */
final readonly class MailSettings
{
    /** STARTTLS auf Port 587 oder direktes TLS auf Port 465. */
    public const ENCRYPTIONS = ['starttls', 'tls'];
    /** Unverschlüsselt, nur für einen Mailfänger auf dem eigenen Rechner. */
    public const NO_ENCRYPTION = 'none';
    private const LOOPBACK_HOSTS = ['localhost', '127.0.0.1', '::1'];

    public function __construct(
        public string $host,
        public int $port,
        public string $encryption,
        public string $username,
        public string $password,
        public string $fromAddress,
        public string $adminAddress,
    ) {
    }

    /**
     * Auf dem eigenen Rechner verlässt nichts das Gerät; nur dort sind
     * Klartext und Versand ohne Anmeldung erlaubt.
     */
    public static function isLoopback(string $host): bool
    {
        return in_array(strtolower($host), self::LOOPBACK_HOSTS, true);
    }

    public function needsLogin(): bool
    {
        return $this->username !== '';
    }
}
