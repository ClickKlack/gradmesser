<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Tooling;

use PHPUnit\Framework\TestCase;

/**
 * Schützt die Regeln, die eine neue Version sicher ankommen lassen (SPEC 6.5).
 * Apache selbst läuft im Test nicht, geprüft wird die ausgelieferte Konfiguration.
 */
final class HtaccessTest extends TestCase
{
    private static function htaccess(): string
    {
        return (string) file_get_contents(dirname(__DIR__, 4) . '/public/.htaccess');
    }

    public function testEntryFilesAreAlwaysRevalidated(): void
    {
        self::assertMatchesRegularExpression(
            '/<FilesMatch "\^\(index\\\\\.html\|sw\\\\\.js\|manifest\\\\\.webmanifest\|about\\\\\.json\)\$">\s*'
            . 'Header set Cache-Control "no-cache"/',
            self::htaccess(),
        );
    }

    public function testHashedAssetsAreImmutable(): void
    {
        self::assertMatchesRegularExpression(
            '~<If "%\{REQUEST_URI\} =\~ m#\^/assets/#">\s*'
            . 'Header set Cache-Control "public, max-age=31536000, immutable"~',
            self::htaccess(),
        );
    }

    public function testManifestHasItsMimeType(): void
    {
        self::assertStringContainsString('AddType application/manifest+json .webmanifest', self::htaccess());
    }
}
