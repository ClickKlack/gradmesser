<?php

declare(strict_types=1);

namespace Gradmesser\Cli;

use Closure;

/**
 * Logik von bin/generate-vapid-keys: erzeugt ein Schlüsselpaar für Push und gibt
 * es als Zeilen für local/config.php aus. Die Schlüssel landen nie im Git.
 */
final class VapidKeysCommand
{
    /**
     * @param Closure(): array{publicKey: string, privateKey: string} $createKeys
     * @param Closure(string): void $write
     */
    public function __construct(
        private readonly Closure $createKeys,
        private readonly Closure $write,
    ) {
    }

    public function run(): int
    {
        $keys = ($this->createKeys)();
        ($this->write)(
            "// In local/config.php eintragen. Der private Schlüssel ist geheim.\n"
            . "// Wird er ersetzt, müssen alle Geräte die Erinnerung neu einschalten.\n"
            . "'vapid_public_key' => '{$keys['publicKey']}',\n"
            . "'vapid_private_key' => '{$keys['privateKey']}',\n"
            . "// Kontakt für die Push-Dienste der Browser, etwa die Admin-Adresse.\n"
            . "'vapid_subject' => 'mailto:admin@example.org',\n"
        );

        return 0;
    }
}
