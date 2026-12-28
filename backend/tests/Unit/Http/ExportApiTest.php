<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Http;

use Gradmesser\Auth\Role;
use Gradmesser\Report\ReportFile;
use Gradmesser\Tests\Support\AppHarness;
use Gradmesser\Tests\Support\TemporaryDirectory;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;

final class ExportApiTest extends TestCase
{
    private const PASSWORD = 'ein-langes-testpasswort';

    /** Vor dem Anmelden befüllt; danach ist der Admin oder ein gekoppelter Ableser angemeldet. */
    private static function app(Role $role): AppHarness
    {
        $app = new AppHarness([], '2026-12-27T10:00:00Z');
        $app->pdo->exec("INSERT INTO readings (reading_date, year, month, slot, reading_time, current_tenths,
            min_tenths, max_tenths, note, source, created_at, updated_at) VALUES
            ('2025-01-05', 2025, 1, 1, '17:00', -12, -40, 3, NULL, 'app', 'x', 'x'),
            ('2026-12-26', 2026, 12, 5, NULL, 41, 10, 77, '=Notiz', 'app', 'x', 'x')");
        $recorder = $app->createUser('recorder', Role::Recorder);
        $app->createUser('admin', Role::Admin, self::PASSWORD);
        $app->request('POST', '/api/v1/session', ['password' => self::PASSWORD, 'label' => 'PC']);
        if ($role === Role::Recorder) {
            $app->request('POST', '/api/v1/admin/users/' . $recorder->id . '/pairing-code');
            $app->forgetCookies();
            $app->request('POST', '/api/v1/pairing', ['code' => '12345678', 'label' => 'Handy']);
        }

        return $app;
    }

    private static function workbook(ResponseInterface $response): Spreadsheet
    {
        $directory = new TemporaryDirectory();
        try {
            $path = $directory->path . '/export.xlsx';
            file_put_contents($path, (string) $response->getBody());

            return IOFactory::load($path);
        } finally {
            $directory->remove();
        }
    }

    public function testCsvWithFilter(): void
    {
        $response = self::app(Role::Recorder)->request('GET', '/api/v1/export/csv?from=2026&to=2026&fields=min');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('text/csv; charset=utf-8', $response->getHeaderLine('Content-Type'));
        self::assertSame(
            'attachment; filename="Temperaturen_2026.csv"',
            $response->getHeaderLine('Content-Disposition'),
        );
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        self::assertSame(
            "\u{FEFF}Stichtag;Uhrzeit;NT;Abgelesen am;Bemerkung\r\n26.12.2026;;1,0;;'=Notiz\r\n",
            (string) $response->getBody(),
        );
    }

    public function testCsvDefaultsToAllYears(): void
    {
        $response = self::app(Role::Recorder)->request('GET', '/api/v1/export/csv');

        self::assertSame(
            'attachment; filename="Temperaturen_1979-2026.csv"',
            $response->getHeaderLine('Content-Disposition'),
        );
        self::assertStringContainsString("05.01.2025;17:00;-1,2;-4,0;0,3;;\r\n", (string) $response->getBody());
    }

    public function testExcelListWithFilter(): void
    {
        $response = self::app(Role::Recorder)->request('GET', '/api/v1/export/xlsx?from=2025&to=2026&fields=current');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(ReportFile::MIME_TYPE, $response->getHeaderLine('Content-Type'));
        self::assertSame(
            'attachment; filename="Temperaturen_2025-2026.xlsx"',
            $response->getHeaderLine('Content-Disposition'),
        );
        $book = self::workbook($response);
        self::assertSame(['Sichtag'], $book->getSheetNames());
        self::assertEquals(-1.2, $book->getSheet(0)->getCell('C2')->getValue());
        self::assertEquals(4.1, $book->getSheet(0)->getCell('D65')->getValue());
    }

    public function testRejectsInvalidFilter(): void
    {
        $app = self::app(Role::Recorder);

        foreach (['csv?from=2027', 'xlsx?fields=mean', 'csv?from=2026&to=2025'] as $query) {
            $response = $app->request('GET', '/api/v1/export/' . $query);
            self::assertSame(422, $response->getStatusCode());
            self::assertSame(['code' => 'invalid_export'], AppHarness::json($response));
        }
    }

    public function testJsonOnlyForAdmin(): void
    {
        $response = self::app(Role::Admin)->request('GET', '/api/v1/export/json');

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('application/json; charset=utf-8', $response->getHeaderLine('Content-Type'));
        self::assertSame(
            'attachment; filename="Gradmesser_2026-12-27.json"',
            $response->getHeaderLine('Content-Disposition'),
        );
        $data = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($data);
        self::assertCount(2, $data['readings']);
        self::assertSame('2026-12-27T11:00:00+01:00', $data['exported_at']);

        self::assertSame(403, self::app(Role::Recorder)->request('GET', '/api/v1/export/json')->getStatusCode());
    }

    public function testTableOfCurrentView(): void
    {
        $response = self::app(Role::Recorder)->request('POST', '/api/v1/export/table', [
            'title' => 'Rekorde',
            'file_name' => 'Rekorde',
            'tables' => [[
                'name' => 'Höchste HT',
                'header_rows' => 1,
                'rows' => [['Stichtag', 'HT'], ['26.12.2026', ['scaled' => 77, 'decimals' => 1]]],
            ]],
        ]);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('attachment; filename="Rekorde.xlsx"', $response->getHeaderLine('Content-Disposition'));
        $sheet = self::workbook($response)->getSheet(0);
        self::assertSame('Höchste HT', $sheet->getTitle());
        self::assertEquals(7.7, $sheet->getCell('B5')->getValue());
    }

    public function testTableExportTakesTheSource(): void
    {
        $response = self::app(Role::Recorder)->request('POST', '/api/v1/export/table', [
            'title' => 'Dezember 2026',
            'file_name' => 'Dezember_2026',
            'tables' => [['name' => 'Stichtage', 'header_rows' => 0, 'rows' => [['5.12.']]]],
            'source' => 'Quelle: Deutscher Wetterdienst, eigene Auswertung',
        ]);

        self::assertSame(200, $response->getStatusCode());
        $sheet = self::workbook($response)->getSheet(0);
        self::assertSame('Quelle: Deutscher Wetterdienst, eigene Auswertung', $sheet->getCell('A6')->getValue());
    }

    public function testRejectsInvalidTable(): void
    {
        $response = self::app(Role::Recorder)->request('POST', '/api/v1/export/table', [
            'title' => 'Rekorde',
            'file_name' => 'Rekorde.xlsx',
            'tables' => [],
        ]);

        self::assertSame(422, $response->getStatusCode());
        self::assertSame(['code' => 'invalid_export'], AppHarness::json($response));
    }

    public function testNeedsSignedInDevice(): void
    {
        $app = new AppHarness();

        foreach (['csv', 'xlsx', 'json'] as $format) {
            self::assertSame(401, $app->request('GET', '/api/v1/export/' . $format)->getStatusCode());
        }
        self::assertSame(401, $app->request('POST', '/api/v1/export/table', ['title' => 'x'])->getStatusCode());
    }
}
