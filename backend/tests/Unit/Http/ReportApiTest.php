<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Http;

use Gradmesser\Auth\Role;
use Gradmesser\Report\ReportFile;
use Gradmesser\Tests\Support\AppHarness;
use Gradmesser\Tests\Support\TemporaryDirectory;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;

final class ReportApiTest extends TestCase
{
    private const PASSWORD = 'ein-langes-testpasswort';

    private static function adminApp(string $now = '2027-01-02T08:00:00Z'): AppHarness
    {
        $app = new AppHarness([], $now);
        $app->createUser('admin', Role::Admin, self::PASSWORD);
        $app->request('POST', '/api/v1/session', ['password' => self::PASSWORD, 'label' => 'PC']);
        $app->pdo->exec("INSERT INTO readings (reading_date, year, month, slot, current_tenths, min_tenths, max_tenths,
            source, created_at, updated_at) VALUES
            ('2026-11-30', 2026, 11, 6, 41, -12, 77, 'app', 'x', 'x'),
            ('2026-12-31', 2026, 12, 6, -5, -30, 10, 'app', 'x', 'x')");

        return $app;
    }

    private static function workbook(ResponseInterface $response): Spreadsheet
    {
        $directory = new TemporaryDirectory();
        try {
            $path = $directory->path . '/liste.xlsx';
            file_put_contents($path, (string) $response->getBody());

            return IOFactory::load($path);
        } finally {
            $directory->remove();
        }
    }

    public function testDownloadsPreviousMonthByDefault(): void
    {
        $response = self::adminApp()->request('GET', '/api/v1/admin/report/preview');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(ReportFile::MIME_TYPE, $response->getHeaderLine('Content-Type'));
        self::assertSame(
            'attachment; filename="Temperaturen_2026-12.xlsx"',
            $response->getHeaderLine('Content-Disposition'),
        );
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        $sheet = self::workbook($response)->getSheetByName('Sichtag');
        self::assertNotNull($sheet);
        self::assertEquals(-0.5, $sheet->getCell('AX78')->getValue());
    }

    public function testPreviousMonthIsTakenInBerlinTime(): void
    {
        // 31.12. 23:30 UTC ist in Berlin schon der 1. Januar.
        $response = self::adminApp('2026-12-31T23:30:00Z')->request('GET', '/api/v1/admin/report/preview');

        self::assertStringContainsString('Temperaturen_2026-12.xlsx', $response->getHeaderLine('Content-Disposition'));
    }

    public function testChosenMonthLeavesOutLaterReadings(): void
    {
        $response = self::adminApp()->request('GET', '/api/v1/admin/report/preview?month=2026-11');

        self::assertStringContainsString('Temperaturen_2026-11.xlsx', $response->getHeaderLine('Content-Disposition'));
        $book = self::workbook($response);
        self::assertEquals(7.7, $book->getSheetByName('hT')?->getCell('AX77')->getValue());
        self::assertNull($book->getSheetByName('hT')?->getCell('AX78')->getValue());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidMonths(): array
    {
        return [
            'Format' => ['2026-1'],
            'Monat 13' => ['2026-13'],
            'Monat 0' => ['2026-00'],
            'vor 1979' => ['1978-12'],
            'Zukunft' => ['2027-02'],
            'Liste' => ['x&month[]=2026-11'],
        ];
    }

    #[DataProvider('invalidMonths')]
    public function testRejectsInvalidMonth(string $month): void
    {
        $query = str_starts_with($month, 'x&') ? substr($month, 2) : 'month=' . $month;
        $response = self::adminApp()->request('GET', '/api/v1/admin/report/preview?' . $query);

        self::assertSame(422, $response->getStatusCode());
        self::assertSame(['code' => 'report_month_invalid'], AppHarness::json($response));
    }

    public function testAcceptsCurrentAndFirstMonth(): void
    {
        $app = self::adminApp();

        self::assertSame(200, $app->request('GET', '/api/v1/admin/report/preview?month=2027-01')->getStatusCode());
        self::assertSame(200, $app->request('GET', '/api/v1/admin/report/preview?month=1979-01')->getStatusCode());
    }

    public function testOnlyForAdmin(): void
    {
        $app = new AppHarness();

        self::assertSame(401, $app->request('GET', '/api/v1/admin/report/preview')->getStatusCode());
    }

    public function testRecorderDownloadsListUntilTodayInBerlin(): void
    {
        // 31.12. 23:30 UTC ist in Berlin schon der 1. Januar 2027.
        $app = new AppHarness([], '2026-12-31T23:30:00Z');
        $app->pdo->exec("INSERT INTO readings (reading_date, year, month, slot, current_tenths, source, created_at,
            updated_at) VALUES ('2026-12-31', 2026, 12, 6, -5, 'app', 'x', 'x')");
        $recorder = $app->createUser('recorder', Role::Recorder);
        $app->createUser('admin', Role::Admin, self::PASSWORD);
        $app->request('POST', '/api/v1/session', ['password' => self::PASSWORD, 'label' => 'PC']);
        $app->request('POST', '/api/v1/admin/users/' . $recorder->id . '/pairing-code');
        $app->forgetCookies();
        $app->request('POST', '/api/v1/pairing', ['code' => '12345678', 'label' => 'Handy']);

        $response = $app->request('GET', '/api/v1/report');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(
            'attachment; filename="Temperaturen_2027-01-01.xlsx"',
            $response->getHeaderLine('Content-Disposition'),
        );
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        $sheet = self::workbook($response)->getSheetByName('Sichtag');
        self::assertEquals(-0.5, $sheet?->getCell('AX78')->getValue());
        self::assertSame('=IFERROR(AVERAGE(C2:AY2),"")', $sheet?->getCell('BA2')->getValue());
    }

    public function testListNeedsSignedInDevice(): void
    {
        self::assertSame(401, (new AppHarness())->request('GET', '/api/v1/report')->getStatusCode());
    }

    public function testDownloadCarriesReadOnComment(): void
    {
        $app = self::adminApp();
        $app->pdo->exec("UPDATE readings SET read_on = '2027-01-01' WHERE reading_date = '2026-12-31'");
        $app->pdo->exec("UPDATE readings SET read_on = '2026-11-30' WHERE reading_date = '2026-11-30'");

        $book = self::workbook($app->request('GET', '/api/v1/admin/report/preview?month=2026-12'));

        $sheet = $book->getSheetByName('nT');
        self::assertNotNull($sheet);
        self::assertSame('Abgelesen am 01.01.2027', $sheet->getComment('AX78')->getText()->getPlainText());
        self::assertSame(['AX78'], array_keys($sheet->getComments()));
    }
}
