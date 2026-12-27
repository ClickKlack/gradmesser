<?php

declare(strict_types=1);

namespace Gradmesser\Cli;

use Closure;
use Gradmesser\Deploy\DeployException;
use Gradmesser\Deploy\Deployer;

/**
 * Aufrufe von bin/deploy und bin/deploy-check (SPEC 13.7). Der Deployer entsteht
 * erst nach geprüften Argumenten, damit ein Tippfehler nicht an local/deploy.env scheitert.
 */
final class DeployCommand
{
    public const USAGE = "Aufruf: bin/deploy <commit> [--first]\n"
        . "        bin/deploy --rollback [--restore-db]";
    public const CHECK_USAGE = 'Aufruf: bin/deploy-check [<commit>]';

    /**
     * @param Closure(): Deployer $deployer
     * @param Closure(string): void $write
     */
    public function __construct(
        private readonly Closure $deployer,
        private readonly Closure $write,
    ) {
    }

    /**
     * @param list<string> $arguments ohne Programmnamen
     */
    public function deploy(array $arguments): int
    {
        $options = array_values(array_filter($arguments, static fn (string $a): bool => str_starts_with($a, '-')));
        $revisions = array_values(array_diff($arguments, $options));
        if (in_array('--rollback', $options, true)) {
            $valid = $revisions === [] && array_diff($options, ['--rollback', '--restore-db']) === [];

            return $valid
                ? $this->guard(fn (Deployer $d): int => $d->rollback(in_array('--restore-db', $options, true)))
                : $this->usage(self::USAGE);
        }
        if (count($revisions) !== 1 || array_diff($options, ['--first']) !== []) {
            return $this->usage(self::USAGE);
        }

        return $this->guard(fn (Deployer $d): int => $d->deploy($revisions[0], in_array('--first', $options, true)));
    }

    /**
     * @param list<string> $arguments ohne Programmnamen
     */
    public function check(array $arguments): int
    {
        if (count($arguments) > 1 || ($arguments !== [] && str_starts_with($arguments[0], '-'))) {
            return $this->usage(self::CHECK_USAGE);
        }

        return $this->guard(fn (Deployer $d): int => $d->check($arguments[0] ?? 'HEAD'));
    }

    /**
     * @param Closure(Deployer): int $action
     */
    private function guard(Closure $action): int
    {
        try {
            return $action(($this->deployer)());
        } catch (DeployException $exception) {
            ($this->write)('Abbruch: ' . $exception->getMessage() . "\n");

            return 1;
        }
    }

    private function usage(string $usage): int
    {
        ($this->write)($usage . "\n");

        return 2;
    }
}
