<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Http;

use Gradmesser\Auth\Role;
use Gradmesser\Tests\Support\AppHarness;
use PHPUnit\Framework\TestCase;

/**
 * Frühere Werte: Liste, ein Stichtag mit Vergleich und Löschen (SPEC 5.5, 7.3, 12).
 */
final class ReadingHistoryApiTest extends TestCase
{
    private const PASSWORD = 'ein-langes-testpasswort';

    private AppHarness $app;

    protected function setUp(): void
    {
        $this->app = new AppHarness();
        $this->app->createUser('Sohn', Role::Admin, self::PASSWORD);
        $this->app->request('POST', '/api/v1/session', ['password' => self::PASSWORD, 'label' => 'PC']);
        $this->insert('2025-12-15', 2025, 12, 3, 10, -20, 30, null);
        $this->insert('2025-12-20', 2025, 12, 4, 0, -40, 20, '16:50');
        $this->insert('2026-12-20', 2026, 12, 4, 59, null, 80, null, 'Thermometer im Schatten');
        $this->insert('1996-12-20', 1996, 12, 4, -30, -60, 10, null);
    }

    private function insert(
        string $date,
        int $year,
        int $month,
        int $slot,
        ?int $current,
        ?int $min,
        ?int $max,
        ?string $time,
        ?string $note = null,
    ): void {
        $this->app->pdo->prepare(
            "INSERT INTO readings (reading_date, year, month, slot, current_tenths, min_tenths, max_tenths,
                reading_time, read_on, note, source, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'import', 'x', 'x')"
        )->execute([$date, $year, $month, $slot, $current, $min, $max, $time, $time === null ? null : $date, $note]);
    }

    public function testListsReadingsInRange(): void
    {
        $response = $this->app->request('GET', '/api/v1/readings?from=2025-12-16&to=2026-12-31');

        self::assertSame(200, $response->getStatusCode());
        $readings = AppHarness::json($response)['readings'];
        self::assertIsArray($readings);
        self::assertSame(['2025-12-20', '2026-12-20'], array_column($readings, 'reading_date'));
        self::assertSame(
            ['reading_date' => '2025-12-20', 'read_on' => '2025-12-20', 'reading_time' => '16:50',
                'current_tenths' => 0, 'min_tenths' => -40, 'max_tenths' => 20, 'version' => 1, 'note' => null],
            $readings[0],
        );
        self::assertSame('Thermometer im Schatten', $readings[1]['note']);
    }

    public function testRejectsInvalidRanges(): void
    {
        foreach (
            [
            '',
            '?from=2026-12-01',
            '?from=2026-12-31&to=2026-12-01',
            '?from=2026-02-30&to=2026-03-01',
            '?from=20261201&to=2026-12-31',
            '?from=2023-01-01&to=2026-12-31',
            ] as $query
        ) {
            $response = $this->app->request('GET', '/api/v1/readings' . $query);

            self::assertSame(422, $response->getStatusCode(), $query);
            self::assertSame(['code' => 'invalid_range'], AppHarness::json($response), $query);
        }
    }

    public function testAllowsTwoYearsForOfflineReading(): void
    {
        $response = $this->app->request('GET', '/api/v1/readings?from=2024-12-01&to=2026-12-31');

        self::assertSame(200, $response->getStatusCode());
    }

    public function testShowsReadingDateWithComparisonOverAllYears(): void
    {
        $detail = AppHarness::json($this->app->request('GET', '/api/v1/readings/2026-12-20'));

        self::assertSame('2026-12-20', $detail['reading_date']);
        self::assertSame('Thermometer im Schatten', $detail['reading']['note'] ?? null);
        self::assertSame(
            ['start' => '2026-12-16', 'end' => '2026-12-20', 'previous_missing' => true],
            $detail['period'],
        );
        $current = $detail['figures']['current'];
        self::assertSame(59, $current['value']);
        self::assertSame(0, $current['previous_year']);
        self::assertSame(['warm' => 1, 'n' => 3], $current['rank']);
        self::assertSame(2, $current['reference']['n']);
        self::assertSame(['1996-12-20', '2025-12-20', '2026-12-20'], array_column($detail['years'], 'reading_date'));
    }

    public function testShowsEmptyReadingDateWithKnownPrevious(): void
    {
        $detail = AppHarness::json($this->app->request('GET', '/api/v1/readings/2025-12-25'));

        self::assertNull($detail['reading']);
        self::assertSame(
            ['start' => '2025-12-21', 'end' => '2025-12-25', 'previous_missing' => false],
            $detail['period'],
        );
        self::assertNull($detail['figures']['current']['value']);
        self::assertSame([], $detail['years']);
    }

    public function testRejectsDatesThatAreNoReadingDate(): void
    {
        foreach (['2026-12-21', '2026-02-30', 'heute'] as $date) {
            $response = $this->app->request('GET', '/api/v1/readings/' . $date);

            self::assertSame(422, $response->getStatusCode(), $date);
            self::assertSame(['code' => 'invalid_date'], AppHarness::json($response));
        }
    }

    public function testAdminDeletesWithMatchingVersionAndHistoryKeepsOldValues(): void
    {
        $response = $this->app->request('DELETE', '/api/v1/readings/2025-12-20', ['version' => 1]);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['deleted' => true], AppHarness::json($response));
        self::assertNull(AppHarness::json($this->app->request('GET', '/api/v1/readings/2025-12-20'))['reading']);
        $statement = $this->app->pdo->prepare(
            'SELECT reading_date, old_values, new_values, actor FROM reading_history'
        );
        $statement->execute();
        $history = $statement->fetchAll();
        self::assertCount(1, $history);
        self::assertSame('2025-12-20', $history[0]['reading_date']);
        self::assertNull($history[0]['new_values']);
        self::assertSame('user', $history[0]['actor']);
        self::assertStringContainsString('"min_tenths":-40', (string) $history[0]['old_values']);
    }

    public function testDeleteWithStaleVersionGetsConflict(): void
    {
        $response = $this->app->request('DELETE', '/api/v1/readings/2025-12-20', ['version' => 2]);

        self::assertSame(409, $response->getStatusCode());
        self::assertSame('conflict', AppHarness::json($response)['code']);
        self::assertSame(1, AppHarness::json($response)['reading']['version'] ?? null);
        self::assertNotNull(AppHarness::json($this->app->request('GET', '/api/v1/readings/2025-12-20'))['reading']);
    }

    public function testDeleteOfMissingReadingAndInvalidRequests(): void
    {
        self::assertSame(404, $this->app->request('DELETE', '/api/v1/readings/2025-12-25', ['version' => 1])
            ->getStatusCode());
        foreach (
            [
            ['2025-12-20', []],
            ['2025-12-20', ['version' => '1']],
            ['2025-12-20', ['version' => 0]],
            ['2025-12-21', ['version' => 1]],
            ] as [$date, $body]
        ) {
            $response = $this->app->request('DELETE', '/api/v1/readings/' . $date, $body);

            self::assertSame(422, $response->getStatusCode(), $date . json_encode($body));
        }
    }

    public function testOnlyTheAdminMayDelete(): void
    {
        $recorder = $this->app->createUser('Vater', Role::Recorder);
        $this->app->request('POST', '/api/v1/admin/users/' . $recorder->id . '/pairing-code');
        $this->app->forgetCookies();
        $this->app->request('POST', '/api/v1/pairing', ['code' => '12345678', 'label' => 'Handy']);

        $response = $this->app->request('DELETE', '/api/v1/readings/2025-12-20', ['version' => 1]);

        self::assertSame(403, $response->getStatusCode());
        self::assertSame(200, $this->app->request('GET', '/api/v1/readings/2025-12-20')->getStatusCode());
    }

    public function testNeedsSignedInDevice(): void
    {
        $this->app->forgetCookies();

        self::assertSame(401, $this->app->request('GET', '/api/v1/readings/2025-12-20')->getStatusCode());
        self::assertSame(401, $this->app->request('GET', '/api/v1/readings?from=2025-12-01&to=2025-12-31')
            ->getStatusCode());
    }
}
