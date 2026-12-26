<?php

declare(strict_types=1);

namespace Gradmesser\Http;

use DI\Container;
use Gradmesser\Build\BuildInfo;
use Gradmesser\Config\Config;
use Gradmesser\Http\Action\StatusAction;
use Gradmesser\Http\Middleware\SecurityHeadersMiddleware;
use Psr\Log\LoggerInterface;
use Slim\App;
use Slim\Factory\AppFactory as SlimAppFactory;
use Slim\Routing\RouteCollectorProxy;

/**
 * Baut die Slim-Anwendung mit allen Routen und Middleware zusammen.
 *
 * Konfiguration, Build-Info und Logger kommen von außen, damit Tests die
 * Anwendung ohne Dateisystem und ohne echte Umgebung starten können.
 */
final class AppFactory
{
    /**
     * @return App<Container>
     */
    public static function create(Config $config, BuildInfo $buildInfo, LoggerInterface $logger): App
    {
        $container = new Container([
            Config::class => $config,
            BuildInfo::class => $buildInfo,
            LoggerInterface::class => $logger,
        ]);

        /** @var App<Container> $app */
        $app = SlimAppFactory::createFromContainer($container);

        $app->group('/api/v1', function (RouteCollectorProxy $group): void {
            $group->get('/status', StatusAction::class);
        });

        $app->addRoutingMiddleware();
        // Fehlerdetails nur ins Log, nie in die Ausgabe (SPEC 11).
        $app->addErrorMiddleware(false, true, false, $logger);
        // Zuletzt hinzugefügt, also ganz außen: Auch Fehlerantworten tragen die Köpfe.
        $app->add(SecurityHeadersMiddleware::class);

        return $app;
    }
}
