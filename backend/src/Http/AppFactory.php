<?php

declare(strict_types=1);

namespace Gradmesser\Http;

use DI\Container;
use Gradmesser\Build\BuildInfo;
use Gradmesser\Clock\Clock;
use Gradmesser\Clock\SystemClock;
use Gradmesser\Config\Config;
use Gradmesser\Http\Action\Admin\AdminDevicesAction;
use Gradmesser\Http\Action\Admin\ListRecordersAction;
use Gradmesser\Http\Action\Admin\PairingCodeAction;
use Gradmesser\Http\Action\CsrfTokenAction;
use Gradmesser\Http\Action\DevicesAction;
use Gradmesser\Http\Action\LoginAction;
use Gradmesser\Http\Action\LogoutAction;
use Gradmesser\Http\Action\OwnPairingCodeAction;
use Gradmesser\Http\Action\RedeemPairingCodeAction;
use Gradmesser\Http\Action\DueStatusAction;
use Gradmesser\Http\Action\PutReadingAction;
use Gradmesser\Http\Action\ReadingRangesAction;
use Gradmesser\Http\Action\ReadingsAction;
use Gradmesser\Http\Action\StatisticsAction;
use Gradmesser\Http\Action\TablesAction;
use Gradmesser\Http\Action\SettingsAction;
use Gradmesser\Http\Action\ShowSessionAction;
use Gradmesser\Http\Action\StatusAction;
use Gradmesser\Http\Csrf\CsrfStorage;
use Gradmesser\Http\Csrf\SessionCsrfStorage;
use Gradmesser\Http\Middleware\AdminMiddleware;
use Gradmesser\Http\Middleware\AuthenticationMiddleware;
use Gradmesser\Http\Middleware\CsrfMiddleware;
use Gradmesser\Http\Middleware\SecurityHeadersMiddleware;
use Gradmesser\Repository\RateLimitRepository;
use Gradmesser\Security\NativeRandomSource;
use Gradmesser\Security\RandomSource;
use PDO;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Log\LoggerInterface;
use Slim\App;
use Slim\Factory\AppFactory as SlimAppFactory;
use Slim\Psr7\Factory\ResponseFactory;
use Slim\Routing\RouteCollectorProxy;
use Symfony\Component\RateLimiter\Storage\StorageInterface;

use function DI\autowire;
use function DI\get;

/**
 * Baut die Slim-Anwendung mit allen Routen und Middleware zusammen.
 *
 * Konfiguration, Datenbank und Logger kommen von außen. Uhr, Zufall und
 * CSRF-Ablage lassen sich über $overrides ersetzen, damit Tests ohne echte
 * Umgebung laufen.
 */
final class AppFactory
{
    /**
     * @param array<string, mixed> $overrides
     * @return App<Container>
     */
    public static function create(
        Config $config,
        BuildInfo $buildInfo,
        LoggerInterface $logger,
        PDO $pdo,
        array $overrides = [],
    ): App {
        $container = new Container([
            Config::class => $config,
            BuildInfo::class => $buildInfo,
            LoggerInterface::class => $logger,
            PDO::class => $pdo,
            Clock::class => autowire(SystemClock::class),
            RandomSource::class => autowire(NativeRandomSource::class),
            CsrfStorage::class => static fn (): CsrfStorage => new SessionCsrfStorage($config->secureCookies()),
            StorageInterface::class => get(RateLimitRepository::class),
            ResponseFactoryInterface::class => autowire(ResponseFactory::class),
            ...$overrides,
        ]);

        /** @var App<Container> $app */
        $app = SlimAppFactory::createFromContainer($container);
        self::addRoutes($app);

        $app->addBodyParsingMiddleware();
        $app->addRoutingMiddleware();
        // Fehlerdetails nur ins Log, nie in die Ausgabe (SPEC 11).
        $app->addErrorMiddleware(false, true, false, $logger);
        // Zuletzt hinzugefügt, also ganz außen: Auch Fehlerantworten tragen die Köpfe.
        $app->add(SecurityHeadersMiddleware::class);

        return $app;
    }

    /**
     * @param App<Container> $app
     */
    private static function addRoutes(App $app): void
    {
        // Ohne Session und ohne Anmeldung: Deployskript und Über-Seite fragen hier die Version ab.
        $app->get('/api/v1/status', StatusAction::class);

        $app->group('/api/v1', function (RouteCollectorProxy $api): void {
            // Ohne Anmeldung erreichbar: CSRF-Token und die beiden Wege zur Anmeldung.
            $api->get('/csrf', CsrfTokenAction::class);
            $api->post('/pairing', RedeemPairingCodeAction::class);
            $api->post('/session', LoginAction::class);

            $api->group('', function (RouteCollectorProxy $signedIn): void {
                $signedIn->get('/session', ShowSessionAction::class);
                $signedIn->get('/due', DueStatusAction::class);
                $signedIn->get('/readings/ranges', ReadingRangesAction::class);
                $signedIn->get('/readings', ReadingsAction::class . ':list');
                $signedIn->get('/readings/{date}', ReadingsAction::class . ':show');
                $signedIn->get('/statistics/{view}', StatisticsAction::class);
                $signedIn->get('/tables/{view}', TablesAction::class);
                $signedIn->put('/readings/{date}', PutReadingAction::class);
                $signedIn->delete('/readings/{date}', ReadingsAction::class . ':delete')
                    ->add(AdminMiddleware::class);
                $signedIn->get('/settings', SettingsAction::class . ':show');
                $signedIn->put('/settings/target-time', SettingsAction::class . ':updateTargetTime');
                $signedIn->delete('/session', LogoutAction::class);
                $signedIn->post('/pairing/code', OwnPairingCodeAction::class . ':create');
                $signedIn->get('/pairing/code', OwnPairingCodeAction::class . ':status');
                $signedIn->delete('/pairing/code', OwnPairingCodeAction::class . ':cancel');
                $signedIn->get('/devices', DevicesAction::class . ':list');
                $signedIn->patch('/devices/{id}', DevicesAction::class . ':rename');
                $signedIn->delete('/devices/{id}', DevicesAction::class . ':remove');

                $signedIn->group('/admin', function (RouteCollectorProxy $admin): void {
                    $admin->get('/users', ListRecordersAction::class);
                    $admin->post('/users/{id}/pairing-code', PairingCodeAction::class . ':create');
                    $admin->get('/users/{id}/pairing-code', PairingCodeAction::class . ':status');
                    $admin->delete('/users/{id}/pairing-code', PairingCodeAction::class . ':cancel');
                    $admin->get('/devices', AdminDevicesAction::class . ':list');
                    $admin->delete('/devices/{id}', AdminDevicesAction::class . ':revoke');
                })->add(AdminMiddleware::class);
            })->add(AuthenticationMiddleware::class);
        })->add(CsrfMiddleware::class);
    }
}
