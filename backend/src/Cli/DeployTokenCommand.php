<?php

declare(strict_types=1);

namespace Gradmesser\Cli;

use Closure;
use Gradmesser\Deploy\DeployToken;
use Gradmesser\Security\RandomSource;

/**
 * Logik von bin/generate-deploy-token: erzeugt den Schlüssel für das Deployskript
 * (SPEC 13.7). Der Schlüssel gehört nach local/deploy.env, auf den Server kommt
 * nur sein Hash. Beides landet nie im Git.
 */
final class DeployTokenCommand
{
    /**
     * @param Closure(string): void $write
     */
    public function __construct(
        private readonly RandomSource $random,
        private readonly Closure $write,
    ) {
    }

    public function run(): int
    {
        $token = DeployToken::generate($this->random);
        ($this->write)(
            "# 1. In local/deploy.env auf diesem Rechner eintragen. Geheim halten.\n"
            . "DEPLOY_TOKEN=$token\n"
            . "\n"
            . "// 2. In local/config.php auf dem Server eintragen. Das ist nur der Hash.\n"
            . "'deploy_token_hash' => '" . DeployToken::hash($token) . "',\n"
        );

        return 0;
    }
}
