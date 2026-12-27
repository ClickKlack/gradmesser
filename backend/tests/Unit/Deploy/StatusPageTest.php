<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Deploy;

use Gradmesser\Deploy\DeployEnvironment;
use Gradmesser\Deploy\StatusPage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class StatusPageTest extends TestCase
{
    private static function page(MockResponse|TransportException $answer, ?string &$url = null): StatusPage
    {
        $http = new MockHttpClient(static function (string $method, string $to) use ($answer, &$url): MockResponse {
            $url = $method . ' ' . $to;
            if ($answer instanceof TransportException) {
                throw $answer;
            }

            return $answer;
        });

        return new StatusPage($http, DeployEnvironment::fromString(DeployEnvironmentTest::VALID));
    }

    public function testReadsVersionCommitAndUpdating(): void
    {
        $body = '{"version":"0.9.0","build_date":"2027-03-14","commit":"abc1234","updating":true}';

        $status = self::page(new MockResponse($body), $url)->read();

        self::assertSame(['version' => '0.9.0', 'commit' => 'abc1234', 'updating' => true], $status);
        self::assertSame('GET https://gradmesser.example.org/api/v1/status', $url);
    }

    public function testOlderServerWithoutUpdatingIsNotUpdating(): void
    {
        $status = self::page(new MockResponse('{"version":"0.8.0","commit":"abc1234"}'))->read();

        self::assertFalse($status['updating'] ?? true);
    }

    /**
     * @return iterable<string, array{MockResponse|TransportException}>
     */
    public static function noApp(): iterable
    {
        yield 'nicht gefunden' => [new MockResponse('', ['http_code' => 404])];
        yield 'HTML statt JSON' => [new MockResponse('<html>Willkommen</html>')];
        yield 'ohne Version' => [new MockResponse('{"commit":"abc1234"}')];
        yield 'nicht erreichbar' => [new TransportException('Verbindung abgelehnt')];
    }

    #[DataProvider('noApp')]
    public function testWithoutAppThereIsNoStatus(MockResponse|TransportException $answer): void
    {
        self::assertNull(self::page($answer)->read());
    }
}
