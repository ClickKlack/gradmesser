#!/usr/bin/env php
<?php

declare(strict_types=1);

// Der eine Cron-Eintrag (SPEC 9a): prüft, was fällig ist, und führt es aus.
// Ist nichts fällig, endet er sofort.

use Gradmesser\Bootstrap;
use Gradmesser\Cli\CronCommand;
use Gradmesser\Deploy\UpdateLock;
use Gradmesser\Scheduling\Scheduler;

$projectRoot = dirname(__DIR__);
require $projectRoot . '/vendor/autoload.php';

date_default_timezone_set(Bootstrap::TIMEZONE);

try {
    $configPath = getenv('GRADMESSER_CONFIG');
    $container = (new Bootstrap($projectRoot, $configPath === false ? null : $configPath))->createContainer();
    $command = new CronCommand(
        $container->get(Scheduler::class),
        static function (string $text): void {
            fwrite(STDOUT, $text);
        },
        $container->get(UpdateLock::class),
    );
    exit($command->run());
} catch (Throwable $exception) {
    fwrite(STDERR, 'Cron fehlgeschlagen: ' . $exception->getMessage() . "\n");
    exit(1);
}
