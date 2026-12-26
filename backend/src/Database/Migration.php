<?php

declare(strict_types=1);

namespace Gradmesser\Database;

use RuntimeException;

/**
 * Eine nummerierte SQL-Datei aus backend/migrations, etwa 0001_initial_schema.sql.
 */
final class Migration
{
    private const FILE_PATTERN = '/^(\d{4})_([a-z0-9_]+)\.sql$/';

    private function __construct(
        public readonly int $version,
        public readonly string $name,
        public readonly string $sql,
    ) {
    }

    public static function fromFile(string $path): self
    {
        if (preg_match(self::FILE_PATTERN, basename($path), $matches) !== 1) {
            throw new RuntimeException(
                'Ungültiger Dateiname für eine Migration: ' . basename($path) . ' (erwartet 0001_name.sql)'
            );
        }
        $sql = (string) file_get_contents($path);
        if (trim($sql) === '') {
            throw new RuntimeException('Die Migration ' . basename($path) . ' ist leer.');
        }

        return new self((int) $matches[1], $matches[2], $sql);
    }

    /**
     * Prüfsumme über den Inhalt. Zeilenenden werden vereinheitlicht, damit ein
     * Checkout unter Windows nicht als Änderung gilt.
     */
    public function checksum(): string
    {
        return hash('sha256', str_replace("\r\n", "\n", $this->sql));
    }

    public function label(): string
    {
        return sprintf('%04d_%s', $this->version, $this->name);
    }
}
