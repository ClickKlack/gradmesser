<?php

declare(strict_types=1);

namespace Gradmesser;

use DI\Container;
use Gradmesser\Build\BuildInfo;
use Gradmesser\Clock\Clock;
use Gradmesser\Clock\SystemClock;
use Gradmesser\Config\Config;
use Gradmesser\Deploy\UpdateLock;
use Gradmesser\Http\Csrf\CsrfStorage;
use Gradmesser\Http\Csrf\SessionCsrfStorage;
use Gradmesser\Mail\Mailer;
use Gradmesser\Mail\SmtpMailer;
use Gradmesser\Mail\UnconfiguredMailer;
use Gradmesser\Push\PushSender;
use Gradmesser\Push\UnconfiguredPushSender;
use Gradmesser\Push\WebPushSender;
use PHPMailer\PHPMailer\PHPMailer;
use Slim\Psr7\Factory\RequestFactory;
use Slim\Psr7\Factory\StreamFactory;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\HttpClient\Psr18Client;
use Gradmesser\Repository\RateLimitRepository;
use Gradmesser\Repository\ScheduledTaskRepository;
use Gradmesser\Station\CurrentWeatherUpdater;
use Gradmesser\Station\DwdClient;
use Gradmesser\Station\StationUpdater;
use Gradmesser\Settings\StationSetting;
use Gradmesser\Repository\CurrentWeatherRepository;
use Gradmesser\Repository\StationValueRepository;
use Gradmesser\Repository\TransactionRunner;
use Gradmesser\Scheduling\CurrentWeatherTask;
use Gradmesser\Scheduling\StationTask;
use Gradmesser\Scheduling\BackupTask;
use Gradmesser\Scheduling\CleanupTask;
use Gradmesser\Scheduling\ReminderTask;
use Gradmesser\Scheduling\ReportDeliveryTask;
use Gradmesser\Scheduling\Scheduler;
use Gradmesser\Security\NativeRandomSource;
use Gradmesser\Security\RandomSource;
use PDO;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Log\LoggerInterface;
use Slim\Psr7\Factory\ResponseFactory;
use Symfony\Component\RateLimiter\Storage\StorageInterface;

use function DI\autowire;
use function DI\get;

/**
 * Gemeinsamer Container für Web und Cron, damit beide dieselben Bausteine nutzen.
 * Uhr, Zufall und CSRF-Ablage lassen sich über $overrides ersetzen.
 */
final class ContainerFactory
{
    /**
     * @param array<string, mixed> $overrides
     */
    public static function create(
        Config $config,
        BuildInfo $buildInfo,
        LoggerInterface $logger,
        PDO $pdo,
        array $overrides = [],
    ): Container {
        return new Container([
            Config::class => $config,
            BuildInfo::class => $buildInfo,
            LoggerInterface::class => $logger,
            PDO::class => $pdo,
            Clock::class => autowire(SystemClock::class),
            RandomSource::class => autowire(NativeRandomSource::class),
            CsrfStorage::class => static fn (): CsrfStorage => new SessionCsrfStorage($config->secureCookies()),
            StorageInterface::class => get(RateLimitRepository::class),
            ResponseFactoryInterface::class => autowire(ResponseFactory::class),
            PushSender::class => static function () use ($config): PushSender {
                $settings = $config->pushSettings();
                if ($settings === null) {
                    return new UnconfiguredPushSender();
                }
                $streams = new StreamFactory();
                // Kurze Fristen: Ein hängender Push-Dienst darf den Cron nicht aufhalten.
                $client = new Psr18Client(
                    HttpClient::create(['timeout' => 10, 'max_duration' => 15]),
                    new ResponseFactory(),
                    $streams,
                );

                return new WebPushSender($settings, $client, new RequestFactory(), $streams);
            },
            Translator::class => static fn (): Translator => Translator::fromFile(
                dirname(__DIR__) . '/resources/lang/de.php'
            ),
            Mailer::class => static function () use ($config): Mailer {
                $settings = $config->mailSettings();

                return $settings === null
                    ? new UnconfiguredMailer()
                    // true: PHPMailer meldet Fehler als Ausnahme statt nur über ErrorInfo.
                    : new SmtpMailer($settings, static fn (): PHPMailer => new PHPMailer(true));
            },
            DwdClient::class => static fn (): DwdClient => new DwdClient(HttpClient::create()),
            // Zwischendateien neben der Datenbank: sicher außerhalb des Webroots (SPEC 7.5).
            StationUpdater::class => static fn (Container $c): StationUpdater => new StationUpdater(
                $c->get(DwdClient::class),
                $c->get(StationValueRepository::class),
                $c->get(StationSetting::class),
                $c->get(TransactionRunner::class),
                dirname($config->databasePath()),
            ),
            CurrentWeatherUpdater::class => static fn (Container $c): CurrentWeatherUpdater
                => new CurrentWeatherUpdater(
                    $c->get(DwdClient::class),
                    $c->get(CurrentWeatherRepository::class),
                    $c->get(TransactionRunner::class),
                    dirname($config->databasePath()),
                ),
            UpdateLock::class => static fn (): UpdateLock => UpdateLock::inProject(dirname(__DIR__, 2)),
            // Reihenfolge wie in SPEC 9a: Erinnerungen immer zuerst.
            Scheduler::class => static fn (Container $c): Scheduler => new Scheduler(
                [
                    $c->get(ReminderTask::class),
                    $c->get(BackupTask::class),
                    $c->get(StationTask::class),
                    $c->get(CurrentWeatherTask::class),
                    $c->get(ReportDeliveryTask::class),
                    $c->get(CleanupTask::class),
                ],
                $c->get(ScheduledTaskRepository::class),
                $c->get(Clock::class),
                $c->get(LoggerInterface::class),
            ),
            ...$overrides,
        ]);
    }
}
