<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Station;

use Gradmesser\Station\DwdClient;
use Gradmesser\Station\StationException;
use Gradmesser\Station\WeatherReportId;
use Gradmesser\Tests\Support\TemporaryDirectory;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class DwdClientTest extends TestCase
{
    private const LISTING = '<a href="../">../</a>'
        . '<a href="tageswerte_KL_00042_19790101_20251231_hist.zip">tageswerte_KL_00042_…</a>'
        . '<a href="tageswerte_KL_00043_19790101_20251231_hist.zip">tageswerte_KL_00043_…</a>';

    private TemporaryDirectory $directory;
    /** @var list<array{string, string, array<string, mixed>}> */
    private array $requests = [];

    protected function setUp(): void
    {
        $this->directory = new TemporaryDirectory();
    }

    protected function tearDown(): void
    {
        $this->directory->remove();
    }

    private function client(MockResponse ...$responses): DwdClient
    {
        $queue = $responses;

        return new DwdClient(new MockHttpClient(
            function (string $method, string $url, array $options) use (&$queue): MockResponse {
                $this->requests[] = [$method, $url, $options];

                return array_shift($queue) ?? new MockResponse('', ['http_code' => 404]);
            },
        ));
    }

    public function testFindsTheHistoricalFileOfTheStation(): void
    {
        $client = $this->client(new MockResponse(self::LISTING));

        self::assertSame(
            'tageswerte_KL_00042_19790101_20251231_hist.zip',
            $client->findFile('daily/kl/historical/', 'tageswerte_KL_00042_\d{8}_\d{8}_hist\.zip'),
        );
        self::assertSame(
            ['GET', DwdClient::BASE_URL . 'daily/kl/historical/'],
            [$this->requests[0][0], $this->requests[0][1]],
        );
        self::assertEquals(20, $this->requests[0][2]['max_duration']);
    }

    public function testUnknownStationHasNoFile(): void
    {
        $client = $this->client(new MockResponse(self::LISTING));

        self::assertNull($client->findFile('daily/kl/historical/', 'tageswerte_KL_00044_\d{8}_\d{8}_hist\.zip'));
    }

    public function testDownloadsIntoTheTargetFile(): void
    {
        $client = $this->client(new MockResponse(['PK', "\x03\x04", 'Rest']));
        $target = $this->directory->path . '/a.zip';

        $client->download('daily/kl/recent/', 'tageswerte_KL_00042_akt.zip', $target);

        self::assertSame("PK\x03\x04Rest", file_get_contents($target));
        self::assertSame(DwdClient::BASE_URL . 'daily/kl/recent/tageswerte_KL_00042_akt.zip', $this->requests[0][1]);
    }

    public function testErrorStatusIsReported(): void
    {
        $client = $this->client(new MockResponse('', ['http_code' => 503]));

        $this->expectException(StationException::class);
        $this->expectExceptionMessage('Der DWD antwortet mit 503 für daily/kl/recent/.');

        $client->findFile('daily/kl/recent/', 'x');
    }

    public function testUnreachableServerIsReported(): void
    {
        $client = $this->client(new MockResponse('', ['error' => 'Zeitlimit überschritten']));

        $this->expectExceptionMessage('Abruf beim DWD schlug fehl: Zeitlimit überschritten');

        $client->findFile('daily/kl/recent/', 'x');
    }

    public function testBrokenTransferIsReported(): void
    {
        $client = $this->client(new MockResponse((static function (): \Generator {
            yield 'PK';
            throw new TransportException('Verbindung abgebrochen');
        })()));

        $this->expectExceptionMessage('Abruf beim DWD schlug fehl: Verbindung abgebrochen');

        $client->download('daily/kl/recent/', 'a.zip', $this->directory->path . '/a.zip');
    }

    public function testUnwritableTargetIsReported(): void
    {
        $client = $this->client(new MockResponse('PK'));

        $this->expectExceptionMessage('Zwischendatei für den Abruf ließ sich nicht anlegen.');

        @$client->download('daily/kl/recent/', 'a.zip', $this->directory->path . '/fehlt/a.zip');
    }

    public function testLoadsTheWeatherReport(): void
    {
        $client = $this->client(new MockResponse("Kopf\r\nZeile\r\n"));

        self::assertSame("Kopf\r\nZeile\r\n", $client->weatherReport(WeatherReportId::fromInput('P0042')));
        self::assertSame(DwdClient::WEATHER_REPORT_URL . 'P0042-BEOB.csv', $this->requests[0][1]);
        self::assertEquals(20, $this->requests[0][2]['max_duration']);
    }

    public function testMissingWeatherReportIsReported(): void
    {
        $client = $this->client(new MockResponse('', ['http_code' => 404]));

        $this->expectException(StationException::class);
        $this->expectExceptionMessage('Der DWD antwortet mit 404 für P0042-BEOB.csv.');

        $client->weatherReport(WeatherReportId::fromInput('P0042'));
    }

    public function testBrokenWeatherReportIsReported(): void
    {
        $client = $this->client(new MockResponse((static function (): \Generator {
            yield 'Kopf';
            throw new TransportException('Verbindung abgebrochen');
        })()));

        $this->expectException(StationException::class);
        $this->expectExceptionMessage('Abruf beim DWD schlug fehl: Verbindung abgebrochen');

        $client->weatherReport(WeatherReportId::fromInput('P0042'));
    }
}
