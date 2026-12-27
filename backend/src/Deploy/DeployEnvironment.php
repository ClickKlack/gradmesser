<?php

declare(strict_types=1);

namespace Gradmesser\Deploy;

/**
 * Angaben aus local/deploy.env (SPEC 13.7). Zugangsdaten stehen dort nicht: Die
 * Anmeldung regelt SSH mit Host-Eintrag und Schlüssel des Menschen. Fehlt etwas,
 * bricht das Skript mit dem Namen des Eintrags ab.
 */
final class DeployEnvironment
{
    private const HOST = '/^[A-Za-z0-9][A-Za-z0-9._@-]*$/';
    // Absolut, ohne .. und ohne Zeichen, die in der Shell des Servers etwas bedeuten.
    private const DIRECTORY = '#^/(?!.*\.\.)[A-Za-z0-9._/-]+$#';
    private const URL = '#^https://[^\s/?\#]+(/[^\s?\#]*)?$#';
    private const PHP = '#^[A-Za-z0-9._/-]+$#';

    private function __construct(
        public readonly string $sshHost,
        public readonly string $remoteDirectory,
        public readonly string $siteUrl,
        public readonly string $php,
    ) {
    }

    public static function fromFile(string $path): self
    {
        if (!is_file($path)) {
            throw new DeployException(
                'local/deploy.env fehlt. Vorlage: deploy.env.example.',
            );
        }

        return self::fromString((string) file_get_contents($path));
    }

    public static function fromString(string $content): self
    {
        $values = self::parse($content);

        return new self(
            self::require($values, 'DEPLOY_SSH_HOST', self::HOST, 'ein Host-Eintrag aus ~/.ssh/config'),
            rtrim(self::require($values, 'DEPLOY_REMOTE_DIR', self::DIRECTORY, 'ein absoluter Pfad'), '/'),
            rtrim(self::require($values, 'DEPLOY_SITE_URL', self::URL, 'eine https-Adresse'), '/'),
            self::require($values, 'DEPLOY_PHP', self::PHP, 'der PHP-Befehl auf dem Server, etwa php'),
        );
    }

    /** Ziel für rsync und ssh, etwa host:/pfad/. */
    public function rsyncTarget(): string
    {
        return $this->sshHost . ':' . $this->remoteDirectory . '/';
    }

    /**
     * @return array<string, string>
     */
    private static function parse(string $content): array
    {
        $values = [];
        foreach (preg_split('/\R/', $content) ?: [] as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
                continue;
            }
            [$key, $value] = explode('=', $line, 2);
            $values[trim($key)] = trim(trim($value), '"\'');
        }

        return $values;
    }

    /**
     * @param array<string, string> $values
     */
    private static function require(array $values, string $key, string $pattern, string $expected): string
    {
        $value = $values[$key] ?? '';
        if ($value === '') {
            throw new DeployException("local/deploy.env: {$key} fehlt.");
        }
        if (preg_match($pattern, $value) !== 1) {
            throw new DeployException("local/deploy.env: {$key} muss {$expected} sein.");
        }

        return $value;
    }
}
