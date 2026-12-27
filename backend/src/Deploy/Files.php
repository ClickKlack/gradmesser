<?php

declare(strict_types=1);

namespace Gradmesser\Deploy;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Kopieren und Löschen von Ordnern für den Bau eines Releases.
 */
final class Files
{
    public static function remove(string $path): void
    {
        if (is_link($path) || is_file($path)) {
            unlink($path);

            return;
        }
        if (!is_dir($path)) {
            return;
        }
        foreach (self::walk($path, RecursiveIteratorIterator::CHILD_FIRST) as $item) {
            $item->isDir() && !$item->isLink() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($path);
    }

    /**
     * Kopiert eine Datei oder einen Ordner samt Inhalt; der Zielordner entsteht dabei.
     */
    public static function copy(string $source, string $target): void
    {
        if (!file_exists($source)) {
            throw new DeployException('Im gebauten Stand fehlt ' . basename($source) . '.');
        }
        if (is_file($source)) {
            self::ensureDirectory(dirname($target));
            copy($source, $target);

            return;
        }
        self::ensureDirectory($target);
        foreach (self::walk($source, RecursiveIteratorIterator::SELF_FIRST) as $item) {
            $destination = $target . substr($item->getPathname(), strlen($source));
            $item->isDir() ? self::ensureDirectory($destination) : copy($item->getPathname(), $destination);
        }
    }

    public static function ensureDirectory(string $path): void
    {
        if (!is_dir($path)) {
            mkdir($path, 0o755, true);
        }
    }

    /**
     * @param RecursiveIteratorIterator::SELF_FIRST|RecursiveIteratorIterator::CHILD_FIRST $mode
     * @return iterable<SplFileInfo>
     */
    private static function walk(string $path, int $mode): iterable
    {
        /** @var iterable<SplFileInfo> */
        return new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
            $mode,
        );
    }
}
