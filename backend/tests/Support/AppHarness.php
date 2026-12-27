<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Support;

use DI\Container;
use Gradmesser\Auth\Role;
use Gradmesser\Auth\User;
use Gradmesser\Auth\UserAdministration;
use Gradmesser\Build\BuildInfo;
use Gradmesser\Clock\Clock;
use Gradmesser\Config\Config;
use Gradmesser\Deploy\UpdateLock;
use Gradmesser\Http\AppFactory;
use Gradmesser\Http\Csrf\ArrayCsrfStorage;
use Gradmesser\Http\Csrf\CsrfStorage;
use Gradmesser\Mail\Mailer;
use Gradmesser\Push\PushSender;
use Gradmesser\Repository\UserRepository;
use Gradmesser\Security\PasswordHasher;
use Gradmesser\Security\RandomSource;
use PDO;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\AbstractLogger;
use Slim\App;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Factory\StreamFactory;
use Stringable;

/**
 * Startet die ganze Anwendung gegen SQLite im Speicher und merkt sich Cookies
 * und CSRF-Token wie ein Browser.
 */
final class AppHarness
{
    public const IP = '192.0.2.10';

    public readonly PDO $pdo;
    public readonly FixedClock $clock;
    public readonly SequenceRandomSource $random;
    public readonly FakeMailer $mailer;
    public readonly FakePushSender $push;
    /** @var list<array{level: string, message: string, context: array<mixed>}> */
    public array $logged = [];

    /** Datei des Aktualisierungsmodus in einem eigenen Ordner, nie im Projekt. */
    public readonly string $updateLockPath;

    /** @var App<Container> */
    private readonly App $app;
    /** @var array<string, string> */
    private array $cookies = [];
    /** @var array<string, mixed>|null */
    private ?array $csrfToken = null;

    /**
     * @param array<string, mixed> $config
     * @param array<string, mixed> $overrides weitere Dienste für den Container, etwa ein Migrator
     */
    public function __construct(array $config = [], string $now = '2027-03-14T15:00:00Z', array $overrides = [])
    {
        $this->pdo = TestDatabase::create();
        $this->clock = FixedClock::at($now);
        $this->random = new SequenceRandomSource();
        $this->mailer = new FakeMailer();
        $this->push = new FakePushSender();
        $this->updateLockPath = sys_get_temp_dir() . '/gradmesser-lock-' . bin2hex(random_bytes(6)) . '/updating';
        $logged = &$this->logged;
        $logger = new class ($logged) extends AbstractLogger {
            /** @param list<array{level: string, message: string, context: array<mixed>}> $logged */
            public function __construct(private array &$logged)
            {
            }

            public function log($level, string|Stringable $message, array $context = []): void
            {
                $this->logged[] = ['level' => (string) $level, 'message' => (string) $message, 'context' => $context];
            }
        };
        $this->app = AppFactory::create(
            Config::fromArray([
                'log_path' => '/nicht/benutzt',
                'database_path' => '/nicht/benutzt.sqlite',
                'repository_url' => 'https://example.org/gradmesser',
                ...$config,
            ]),
            BuildInfo::fromArray(['version' => '1.9.0', 'build_date' => '2027-03-14', 'commit' => 'abc1234']),
            $logger,
            $this->pdo,
            [
                Clock::class => $this->clock,
                RandomSource::class => $this->random,
                CsrfStorage::class => new ArrayCsrfStorage(),
                PasswordHasher::class => self::fastHasher(),
                Mailer::class => $this->mailer,
                PushSender::class => $this->push,
                UpdateLock::class => new UpdateLock($this->updateLockPath),
                ...$overrides,
            ],
        );
    }

    /** Simuliert das Deployskript, das die Sperrdatei per SFTP anlegt oder entfernt. */
    public function setUpdating(bool $updating): void
    {
        $directory = dirname($this->updateLockPath);
        if ($updating) {
            if (!is_dir($directory)) {
                mkdir($directory, 0700, true);
            }
            touch($this->updateLockPath);

            return;
        }
        if (is_file($this->updateLockPath)) {
            unlink($this->updateLockPath);
            rmdir($directory);
        }
    }

    /**
     * Dienst aus dem Container der laufenden Anwendung, etwa für Aufgaben des Crons.
     *
     * @template T of object
     * @param class-string<T> $id
     * @return T
     */
    public function service(string $id): object
    {
        $service = $this->app->getContainer()->get($id);
        if (!$service instanceof $id) {
            throw new \RuntimeException('Dienst nicht gefunden: ' . $id);
        }

        return $service;
    }

    /**
     * @param array<string, mixed>|null $body
     * @param array<string, string> $headers zusätzliche Kopfzeilen, etwa Authorization
     */
    public function request(
        string $method,
        string $path,
        ?array $body = null,
        bool $withCsrf = true,
        string $ip = self::IP,
        array $headers = [],
    ): ResponseInterface {
        if ($withCsrf && !in_array($method, ['GET', 'HEAD'], true)) {
            $body = [...($body ?? []), ...$this->csrfToken()];
        }
        $request = (new ServerRequestFactory())
            ->createServerRequest($method, $path, ['REMOTE_ADDR' => $ip])
            ->withHeader('Accept', 'application/json')
            ->withCookieParams($this->cookies);
        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }
        if ($body !== null) {
            $request = $request
                ->withHeader('Content-Type', 'application/json')
                ->withBody((new StreamFactory())->createStream(json_encode($body, JSON_THROW_ON_ERROR)));
        }
        $response = $this->app->handle($request);
        $this->storeCookies($response);

        return $response;
    }

    /**
     * @return array<mixed>
     */
    public static function json(ResponseInterface $response): array
    {
        $data = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);

        return is_array($data) ? $data : [];
    }

    public function cookie(string $name): ?string
    {
        return $this->cookies[$name] ?? null;
    }

    public function setCookie(string $name, string $value): void
    {
        $this->cookies[$name] = $value;
    }

    /**
     * Cookies eines Geräts merken, um später als dieses Gerät weiterzumachen.
     *
     * @return array<string, string>
     */
    public function saveCookies(): array
    {
        return $this->cookies;
    }

    /**
     * @param array<string, string> $cookies
     */
    public function restoreCookies(array $cookies): void
    {
        $this->cookies = $cookies;
    }

    public function forgetCookies(): void
    {
        $this->cookies = [];
    }

    public function createUser(string $name, Role $role, ?string $password = null): User
    {
        return (new UserAdministration(new UserRepository($this->pdo, $this->clock), self::fastHasher()))
            ->create($name, $role, $password);
    }

    /**
     * Niedrigste Kosten für bcrypt, damit Tests nicht warten.
     */
    public static function fastHasher(): PasswordHasher
    {
        return new PasswordHasher(['cost' => 4]);
    }

    /**
     * @return array<string, mixed>
     */
    private function csrfToken(): array
    {
        if ($this->csrfToken === null) {
            $this->csrfToken = self::json($this->request('GET', '/api/v1/csrf'));
        }

        return $this->csrfToken;
    }

    private function storeCookies(ResponseInterface $response): void
    {
        foreach ($response->getHeader('Set-Cookie') as $header) {
            [$pair] = explode(';', $header, 2);
            [$name, $value] = array_pad(explode('=', $pair, 2), 2, '');
            if (str_contains($header, 'Max-Age=0') || $value === '') {
                unset($this->cookies[$name]);
                continue;
            }
            $this->cookies[$name] = rawurldecode($value);
        }
    }
}
