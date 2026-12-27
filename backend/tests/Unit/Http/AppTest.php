<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Http;

use Gradmesser\Build\BuildInfo;
use Gradmesser\Config\Config;
use Gradmesser\Http\AppFactory;
use Gradmesser\Http\Middleware\SecurityHeadersMiddleware;
use Gradmesser\Tests\Support\TestDatabase;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\AbstractLogger;
use Slim\Psr7\Factory\ServerRequestFactory;
use Stringable;

final class AppTest extends TestCase
{
    /** @var list<string> */
    private array $logged = [];

    public function testStatusReturnsBuildInfo(): void
    {
        $response = $this->request('/api/v1/status');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('application/json; charset=utf-8', $response->getHeaderLine('Content-Type'));
        self::assertSame(
            [
                'version' => '1.9.0',
                'build_date' => '2027-03-14',
                'commit' => 'abc1234',
                'repository_url' => 'https://example.org/gradmesser',
                'updating' => false,
            ],
            json_decode((string) $response->getBody(), true)
        );
    }

    public function testEveryResponseCarriesSecurityHeaders(): void
    {
        foreach (['/api/v1/status', '/api/v1/unbekannt'] as $path) {
            $response = $this->request($path);
            foreach (SecurityHeadersMiddleware::HEADERS as $name => $value) {
                self::assertSame($value, $response->getHeaderLine($name), $path . ': ' . $name);
            }
        }
    }

    public function testUnknownRouteGives404WithoutDetails(): void
    {
        $response = $this->request('/api/v1/unbekannt');

        self::assertSame(404, $response->getStatusCode());
        self::assertStringNotContainsString('Slim', (string) $response->getBody());
        self::assertStringNotContainsString('.php', (string) $response->getBody());
    }

    public function testWrongMethodIsRejected(): void
    {
        self::assertSame(405, $this->request('/api/v1/status', 'POST')->getStatusCode());
    }

    public function testErrorsAreLogged(): void
    {
        $this->request('/api/v1/unbekannt');

        self::assertNotEmpty($this->logged);
    }

    private function request(string $path, string $method = 'GET'): ResponseInterface
    {
        $logger = new class ($this->logged) extends AbstractLogger {
            /** @param list<string> $logged */
            public function __construct(private array &$logged)
            {
            }

            public function log($level, string|Stringable $message, array $context = []): void
            {
                $this->logged[] = (string) $message;
            }
        };
        $app = AppFactory::create(
            Config::fromArray([
                'log_path' => '/nicht/benutzt',
                'database_path' => '/nicht/benutzt.sqlite',
                'repository_url' => 'https://example.org/gradmesser',
            ]),
            BuildInfo::fromArray(['version' => '1.9.0', 'build_date' => '2027-03-14', 'commit' => 'abc1234']),
            $logger,
            TestDatabase::create(),
        );
        $request = (new ServerRequestFactory())->createServerRequest($method, $path)
            ->withHeader('Accept', 'application/json');

        return $app->handle($request);
    }
}
