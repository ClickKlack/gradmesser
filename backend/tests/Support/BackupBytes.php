<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Support;

/**
 * Inhalt einer gültigen Sicherung: eine leere Gradmesser-Datenbank mit allen
 * Migrationen, wie sie bin/maintenance backup liefern würde.
 */
final class BackupBytes
{
    public static function valid(): string
    {
        $file = tempnam(sys_get_temp_dir(), 'gradmesser-backup-');
        unlink((string) $file);
        TestDatabase::create()->prepare('VACUUM INTO ?')->execute([$file]);
        $content = (string) file_get_contents((string) $file);
        unlink((string) $file);

        return $content;
    }
}
