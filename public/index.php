<?php

declare(strict_types=1);

use Gradmesser\Bootstrap;
use Gradmesser\Translator;

$projectRoot = dirname(__DIR__);
require $projectRoot . '/vendor/autoload.php';

date_default_timezone_set(Bootstrap::TIMEZONE);

try {
    $configPath = getenv('GRADMESSER_CONFIG');
    $app = (new Bootstrap($projectRoot, $configPath === false ? null : $configPath))->createApp();
} catch (Throwable $exception) {
    // Ursache nur ins Server-Log, Besucher sehen eine neutrale Meldung (SPEC 11).
    error_log('Gradmesser startet nicht: ' . $exception->getMessage());
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    echo Translator::fromFile($projectRoot . '/backend/resources/lang/de.php')->text('startup_failed');
    exit;
}

$app->run();
