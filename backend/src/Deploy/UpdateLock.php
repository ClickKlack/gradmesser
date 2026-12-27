<?php

declare(strict_types=1);

namespace Gradmesser\Deploy;

/**
 * Aktualisierungsmodus während eines Deployments (SPEC 13.7). Das Deployskript
 * legt die Datei per SFTP an und entfernt sie danach; solange sie da ist,
 * antwortet die Schnittstelle mit 503 und die App erfasst offline weiter.
 */
final class UpdateLock
{
    /** Ordner neben dem Webroot, den nur das Deployskript beschreibt. */
    public const DIRECTORY = '.deploy';
    public const FILE = 'updating';

    public function __construct(private readonly string $path)
    {
    }

    public static function inProject(string $projectRoot): self
    {
        return new self($projectRoot . '/' . self::DIRECTORY . '/' . self::FILE);
    }

    public function isActive(): bool
    {
        return is_file($this->path);
    }
}
