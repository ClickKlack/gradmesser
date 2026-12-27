<?php

declare(strict_types=1);

namespace Gradmesser\Deploy;

use Gradmesser\Tooling\SemanticVersion;

/**
 * Gebauter Stand, bereit zum Abgleich mit dem Server.
 */
final class Release
{
    /**
     * @param list<string> $migrations Kennungen wie 0005_settings, aufsteigend
     */
    public function __construct(
        public readonly string $directory,
        public readonly SemanticVersion $version,
        public readonly string $revision,
        public readonly string $commit,
        public readonly array $migrations,
    ) {
    }
}
