<?php

declare(strict_types=1);

namespace Gradmesser;

use DI\Container;
use Gradmesser\Build\BuildInfo;
use Gradmesser\Clock\Clock;
use Gradmesser\Clock\SystemClock;
use Gradmesser\Config\Config;
use Gradmesser\Http\Csrf\CsrfStorage;
use Gradmesser\Http\Csrf\SessionCsrfStorage;
use Gradmesser\Mail\Mailer;
use Gradmesser\Mail\SmtpMailer;
use Gradmesser\Mail\UnconfiguredMailer;
use PHPMailer\PHPMailer\PHPMailer;
use Gradmesser\Repository\RateLimitRepository;
use Gradmesser\Repository\ScheduledTaskRepository;
use Gradmesser\Scheduling\BackupTask;
use Gradmesser\Scheduling\CleanupTask;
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
            // Reihenfolge wie in SPEC 9a. Erinnerungen kommen später an den Anfang.
            Scheduler::class => static fn (Container $c): Scheduler => new Scheduler(
                [$c->get(BackupTask::class), $c->get(CleanupTask::class)],
                $c->get(ScheduledTaskRepository::class),
                $c->get(Clock::class),
                $c->get(LoggerInterface::class),
            ),
            ...$overrides,
        ]);
    }
}
