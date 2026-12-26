<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Http;

use Gradmesser\Auth\Role;
use Gradmesser\Tests\Support\AppHarness;
use PHPUnit\Framework\TestCase;

final class ReadingsApiTest extends TestCase
{
    private const UUID_A = '11111111-1111-4111-8111-111111111111';
    private const UUID_B = '22222222-2222-4222-8222-222222222222';
    private const UUID_C = '33333333-3333-4333-8333-333333333333';

    private AppHarness $app;

    protected function setUp(): void
    {
        // 14.03.2027, 16:00 Uhr in Berlin.
        $this->app = new AppHarness();
        $this->app->createUser('Vater', Role::Recorder);
        $this->app->createUser('Sohn', Role::Admin, 'ein-langes-testpasswort');
        $this->app->request('POST', '/api/v1/session', ['password' => 'ein-langes-testpasswort', 'label' => 'PC']);
    }

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private static function body(string $uuid, array $overrides = []): array
    {
        return [
            'client_uuid' => $uuid,
            'version' => null,
            'read_on' => '2027-03-10',
            'reading_time' => '16:42',
            'current_tenths' => 84,
            'min_tenths' => 21,
            'max_tenths' => 112,
            ...$overrides,
        ];
    }

    private function insert(string $date, int $year, int $month, int $slot, ?int $current, ?int $min, ?int $max): void
    {
        $this->app->pdo->prepare(
            "INSERT INTO readings (reading_date, year, month, slot, current_tenths, min_tenths, max_tenths, source,
                created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, 'import', 'x', 'x')"
        )->execute([$date, $year, $month, $slot, $current, $min, $max]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rows(string $sql): array
    {
        $statement = $this->app->pdo->prepare($sql);
        $statement->execute();

        /** @var list<array<string, mixed>> */
        return $statement->fetchAll();
    }

    private function rowsIn(string $table): int
    {
        return count($this->rows('SELECT id FROM ' . $table));
    }

    public function testCreatesReadingWithComparison(): void
    {
        $this->insert('2026-03-10', 2026, 3, 2, 60, 10, 90);
        $this->insert('2000-03-10', 2000, 3, 2, 20, -10, 50);

        $response = $this->app->request('PUT', '/api/v1/readings/2027-03-10', self::body(self::UUID_A));

        self::assertSame(201, $response->getStatusCode());
        $body = AppHarness::json($response);
        self::assertSame(
            ['reading_date' => '2027-03-10', 'read_on' => '2027-03-10', 'reading_time' => '16:42',
                'current_tenths' => 84, 'min_tenths' => 21, 'max_tenths' => 112, 'version' => 1],
            $body['reading'],
        );
        self::assertSame([], $body['warnings']);
        self::assertSame(['year' => 2026, 'current_tenths' => 60], $body['comparison']['previous_year']);
        self::assertSame(1, $body['comparison']['reference_mean']['n']);
        self::assertEquals(20, $body['comparison']['reference_mean']['mean_tenths']);
        self::assertSame(
            [['field' => 'current', 'kind' => 'warm', 'since' => 2000],
                ['field' => 'min', 'kind' => 'warm', 'since' => 2000],
                ['field' => 'max', 'kind' => 'warm', 'since' => 2000]],
            $body['comparison']['records'],
        );
    }

    public function testRepeatedTransmissionCreatesOnlyOneReading(): void
    {
        $first = $this->app->request('PUT', '/api/v1/readings/2027-03-10', self::body(self::UUID_A));
        $second = $this->app->request('PUT', '/api/v1/readings/2027-03-10', self::body(self::UUID_A));

        self::assertSame(201, $second->getStatusCode());
        self::assertSame((string) $first->getBody(), (string) $second->getBody());
        self::assertSame(1, $this->rowsIn('readings'));
        self::assertSame(1, $this->rowsIn('reading_history'));
        self::assertSame(1, $this->rowsIn('sync_operations'));
    }

    public function testSameUuidForAnotherDateIsRejectedInsteadOfReplayed(): void
    {
        $this->app->request('PUT', '/api/v1/readings/2027-03-10', self::body(self::UUID_A));

        $response = $this->app->request('PUT', '/api/v1/readings/2027-03-05', self::body(self::UUID_A));

        self::assertSame(422, $response->getStatusCode());
        self::assertSame(['code' => 'invalid_request'], AppHarness::json($response));
        self::assertSame(1, $this->rowsIn('readings'));
    }

    public function testSecondDeviceWithoutVersionGetsConflictWithServerState(): void
    {
        $this->app->request('PUT', '/api/v1/readings/2027-03-10', self::body(self::UUID_A));

        $response = $this->app->request('PUT', '/api/v1/readings/2027-03-10', self::body(self::UUID_B, [
            'current_tenths' => 90,
        ]));

        self::assertSame(409, $response->getStatusCode());
        $body = AppHarness::json($response);
        self::assertSame('version_conflict', $body['code']);
        self::assertSame(84, $body['reading']['current_tenths']);
        self::assertSame(1, $this->rowsIn('readings'));
    }

    public function testUpdateWithMatchingVersionRecordsHistory(): void
    {
        $this->app->request('PUT', '/api/v1/readings/2027-03-10', self::body(self::UUID_A));

        $response = $this->app->request('PUT', '/api/v1/readings/2027-03-10', self::body(self::UUID_B, [
            'version' => 1,
            'read_on' => null,
            'reading_time' => null,
            'max_tenths' => null,
        ]));

        self::assertSame(200, $response->getStatusCode());
        $reading = AppHarness::json($response)['reading'];
        self::assertSame([2, null, null], [$reading['version'], $reading['reading_time'], $reading['max_tenths']]);
        $history = $this->rows(
            'SELECT old_values, new_values, actor, user_id, device_id FROM reading_history ORDER BY id'
        );
        self::assertCount(2, $history);
        self::assertNull($history[0]['old_values']);
        self::assertSame('user', $history[1]['actor']);
        self::assertSame(
            ['read_on' => '2027-03-10', 'reading_time' => '16:42', 'current_tenths' => 84, 'min_tenths' => 21,
                'max_tenths' => 112, 'version' => 1],
            json_decode((string) $history[1]['old_values'], true),
        );
        self::assertSame(2, json_decode((string) $history[1]['new_values'], true)['version']);
        self::assertNotNull($history[1]['device_id']);
    }

    public function testStaleVersionGetsConflict(): void
    {
        $this->app->request('PUT', '/api/v1/readings/2027-03-10', self::body(self::UUID_A));
        $this->app->request('PUT', '/api/v1/readings/2027-03-10', self::body(self::UUID_B, ['version' => 1]));

        $response = $this->app->request('PUT', '/api/v1/readings/2027-03-10', self::body(self::UUID_C, [
            'version' => 1,
        ]));

        self::assertSame(409, $response->getStatusCode());
        self::assertSame(2, AppHarness::json($response)['reading']['version']);
    }

    public function testVersionForMissingReadingGetsConflictWithoutServerState(): void
    {
        $response = $this->app->request('PUT', '/api/v1/readings/2027-03-10', self::body(self::UUID_A, [
            'version' => 4,
        ]));

        self::assertSame(409, $response->getStatusCode());
        self::assertNull(AppHarness::json($response)['reading']);
    }

    public function testChangeBetweenReadAndWriteGetsConflict(): void
    {
        $this->app->request('PUT', '/api/v1/readings/2027-03-10', self::body(self::UUID_A));
        // Stellt nach, dass ein anderes Gerät zwischen Lesen und Schreiben gespeichert hat.
        $this->app->pdo->exec('CREATE TRIGGER block BEFORE UPDATE ON readings BEGIN SELECT RAISE(IGNORE); END');

        $response = $this->app->request('PUT', '/api/v1/readings/2027-03-10', self::body(self::UUID_B, [
            'version' => 1,
        ]));

        self::assertSame(409, $response->getStatusCode());
        self::assertSame(1, $this->rowsIn('reading_history'));
    }

    public function testImplausibleValuesNeedConfirmation(): void
    {
        $values = ['current_tenths' => 96, 'min_tenths' => 10, 'max_tenths' => 49];

        $asked = $this->app->request('PUT', '/api/v1/readings/2027-03-10', self::body(self::UUID_A, $values));

        self::assertSame(422, $asked->getStatusCode());
        self::assertSame(
            ['code' => 'confirmation_required',
                'warnings' => [['code' => 'current_above_max', 'field' => null, 'limit_tenths' => null]]],
            AppHarness::json($asked),
        );
        self::assertSame(0, $this->rowsIn('readings'));

        // Dieselbe UUID nach „Stimmt so“: Die Rückfrage wurde nicht als Ergebnis gemerkt.
        $confirmed = $this->app->request('PUT', '/api/v1/readings/2027-03-10', self::body(self::UUID_A, [
            ...$values,
            'confirmed' => true,
        ]));

        self::assertSame(201, $confirmed->getStatusCode());
        self::assertSame('current_above_max', AppHarness::json($confirmed)['warnings'][0]['code']);
    }

    public function testLeapDayIsComparedWithFebruaryTwentyEighth(): void
    {
        $app = new AppHarness(now: '2028-02-29T16:00:00Z');
        $app->createUser('Sohn', Role::Admin, 'ein-langes-testpasswort');
        $app->request('POST', '/api/v1/session', ['password' => 'ein-langes-testpasswort', 'label' => 'PC']);
        $app->pdo->exec("INSERT INTO readings (reading_date, year, month, slot, current_tenths, source, created_at,
            updated_at) VALUES ('2027-02-28', 2027, 2, 6, 20, 'import', 'x', 'x')");

        $response = $app->request('PUT', '/api/v1/readings/2028-02-29', self::body(self::UUID_A, [
            'read_on' => '2028-02-29',
            'current_tenths' => 90,
            'min_tenths' => null,
            'max_tenths' => null,
        ]));

        self::assertSame(422, $response->getStatusCode());
        self::assertSame(
            [['code' => 'above_known_range', 'field' => 'current', 'limit_tenths' => 20]],
            AppHarness::json($response)['warnings'],
        );
    }

    public function testEditingAnImportedReadingProtectsItFromReimport(): void
    {
        $this->insert('2027-03-10', 2027, 3, 2, 80, 20, 110);

        $response = $this->app->request('PUT', '/api/v1/readings/2027-03-10', self::body(self::UUID_A, [
            'version' => 1,
        ]));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame([['source' => 'import', 'version' => 2]], $this->rows('SELECT source, version FROM readings'));
    }

    public function testRejectsInvalidAndFutureDates(): void
    {
        $cases = ['2027-03-11' => 'invalid_date', 'gestern' => 'invalid_date', '2027-03-20' => 'future_date'];
        foreach ($cases as $date => $code) {
            $response = $this->app->request('PUT', '/api/v1/readings/' . $date, self::body(self::UUID_A));
            self::assertSame(422, $response->getStatusCode(), $date);
            self::assertSame(['code' => $code], AppHarness::json($response), $date);
        }
        self::assertSame(0, $this->rowsIn('readings'));
    }

    public function testTodayIsAllowedInGermanLocalTime(): void
    {
        $app = new AppHarness(now: '2027-03-14T23:30:00Z');
        $app->createUser('Sohn', Role::Admin, 'ein-langes-testpasswort');
        $app->request('POST', '/api/v1/session', ['password' => 'ein-langes-testpasswort', 'label' => 'PC']);

        // 23:30 UTC ist in Berlin schon der 15.03., ein Stichtag.
        $response = $app->request('PUT', '/api/v1/readings/2027-03-15', self::body(self::UUID_A, [
            'read_on' => '2027-03-15',
        ]));

        self::assertSame(201, $response->getStatusCode());
    }

    public function testReadingDateCanBeCapturedFromTheMiddleOfTheWindow(): void
    {
        // Heute ist der 14.03., das Fenster des 15.03. beginnt am 13.03.
        $response = $this->app->request('PUT', '/api/v1/readings/2027-03-15', self::body(self::UUID_A, [
            'read_on' => '2027-03-14',
        ]));

        self::assertSame(201, $response->getStatusCode());
        self::assertSame('2027-03-14', AppHarness::json($response)['reading']['read_on']);
    }

    public function testReadMomentMustLieInTheWindowAndNotInTheFuture(): void
    {
        $cases = [
            ['2027-03-10', '2027-03-07'],
            ['2027-03-10', '2027-03-13'],
            ['2027-03-15', '2027-03-15'],
        ];
        foreach ($cases as [$date, $readOn]) {
            $response = $this->app->request('PUT', '/api/v1/readings/' . $date, self::body(self::UUID_A, [
                'read_on' => $readOn,
            ]));
            self::assertSame(['code' => 'read_on_outside_window'], AppHarness::json($response), $readOn);
        }

        $edges = ['2027-03-08' => self::UUID_B, '2027-03-12' => self::UUID_C];
        foreach ($edges as $readOn => $uuid) {
            $this->app->pdo->exec('DELETE FROM readings');
            $response = $this->app->request('PUT', '/api/v1/readings/2027-03-10', self::body($uuid, [
                'read_on' => $readOn,
            ]));
            self::assertSame(201, $response->getStatusCode(), $readOn);
        }
    }

    public function testUnknownMomentFromPaperIsAllowedForMissedReadingDates(): void
    {
        $response = $this->app->request('PUT', '/api/v1/readings/2027-02-20', self::body(self::UUID_A, [
            'read_on' => null,
            'reading_time' => null,
        ]));

        self::assertSame(201, $response->getStatusCode());
        $reading = AppHarness::json($response)['reading'];
        self::assertSame([null, null], [$reading['read_on'], $reading['reading_time']]);
    }

    public function testRejectsInvalidBodies(): void
    {
        $response = $this->app->request('PUT', '/api/v1/readings/2027-03-10', self::body(self::UUID_A, [
            'max_tenths' => 601,
        ]));
        self::assertSame(['code' => 'value_out_of_range'], AppHarness::json($response));

        $response = $this->app->request('PUT', '/api/v1/readings/2027-03-10', ['client_uuid' => self::UUID_A]);
        self::assertSame(['code' => 'values_missing'], AppHarness::json($response));
    }

    public function testNeedsSignedInDeviceAndLogsNoValues(): void
    {
        $this->app->request('PUT', '/api/v1/readings/2027-03-10', self::body(self::UUID_A));
        $logged = json_encode($this->app->logged, JSON_THROW_ON_ERROR);
        self::assertStringContainsString('Ablesung gespeichert', $logged);
        self::assertStringNotContainsString(self::UUID_A, $logged);

        $this->app->forgetCookies();
        $response = $this->app->request('PUT', '/api/v1/readings/2027-03-10', self::body(self::UUID_B));
        self::assertSame(401, $response->getStatusCode());
    }
}
