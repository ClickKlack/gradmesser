<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Support;

/**
 * Eigener Ordner je Test, der danach vollständig entfernt wird.
 */
final class TemporaryDirectory
{
    public readonly string $path;

    public function __construct()
    {
        $this->path = sys_get_temp_dir() . '/gradmesser-test-' . bin2hex(random_bytes(6));
        mkdir($this->path, 0700, true);
    }

    public function write(string $relativePath, string $content): string
    {
        $file = $this->path . '/' . $relativePath;
        if (!is_dir(dirname($file))) {
            mkdir(dirname($file), 0700, true);
        }
        file_put_contents($file, $content);

        return $file;
    }

    public function remove(): void
    {
        self::removeRecursive($this->path);
    }

    private static function removeRecursive(string $path): void
    {
        foreach (scandir($path) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $child = $path . '/' . $entry;
            is_dir($child) ? self::removeRecursive($child) : unlink($child);
        }
        rmdir($path);
    }
}
