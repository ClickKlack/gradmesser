<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Http;

use Gradmesser\Auth\Role;
use Gradmesser\Tests\Support\AppHarness;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DueStatusApiTest extends TestCase
{
    private function signedInApp(string $now): AppHarness
    {
        $app = new AppHarness(now: $now);
        $app->createUser('Vater', Role::Recorder);
        $app->createUser('Sohn', Role::Admin, 'ein-langes-testpasswort');
        $app->request('POST', '/api/v1/session', ['password' => 'ein-langes-testpasswort', 'label' => 'PC']);

        return $app;
    }

    private static function insertReading(AppHarness $app, string $date, ?string $time = '17:04'): void
    {
        [$year, $month, $day] = array_map('intval', explode('-', $date));
        $slot = [5 => 1, 10 => 2, 15 => 3, 20 => 4, 25 => 5][$day] ?? 6;
        $app->pdo->prepare(
            "INSERT INTO readings (reading_date, year, month, slot, read_on, reading_time, current_tenths,
                min_tenths, max_tenths, source, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, 34, -12, NULL, 'app', 'x', 'x')"
        )->execute([$date, $year, $month, $slot, $time === null ? null : $date, $time]);
    }

    public function testNeedsSignedInDevice(): void
    {
        $response = (new AppHarness())->request('GET', '/api/v1/due');

        self::assertSame(401, $response->getStatusCode());
        self::assertSame(['code' => 'unauthenticated'], AppHarness::json($response));
    }

    public function testReportsOpenMissedNextAndLastReading(): void
    {
        $app = $this->signedInApp('2026-12-20T14:55:00Z');
        foreach (['2026-11-20', '2026-11-25', '2026-11-30', '2026-12-05', '2026-12-10'] as $date) {
            self::insertReading($app, $date);
        }
        self::insertReading($app, '2026-12-25');

        self::assertSame(
            [
                'today' => '2026-12-20',
                'target_time' => '17:00',
                'open' => ['reading_date' => '2026-12-20', 'state' => 'today', 'window_end' => '2026-12-22'],
                'missed' => ['2026-12-15'],
                'next' => '2026-12-20',
                'last_reading' => [
                    'reading_date' => '2026-12-25',
                    'read_on' => '2026-12-25',
                    'reading_time' => '17:04',
                    'current_tenths' => 34,
                    'min_tenths' => -12,
                    'max_tenths' => null,
                ],
                'recorded' => ['2026-11-20', '2026-11-25', '2026-11-30', '2026-12-05', '2026-12-10'],
            ],
            AppHarness::json($app->request('GET', '/api/v1/due')),
        );
    }

    public function testEmptyDatabaseHasNoLastReading(): void
    {
        $status = AppHarness::json($this->signedInApp('2026-12-26T10:00:00Z')->request('GET', '/api/v1/due'));

        self::assertNull($status['last_reading']);
        self::assertSame(
            ['reading_date' => '2026-12-25', 'state' => 'late', 'window_end' => '2026-12-28'],
            $status['open'],
        );
        self::assertSame('2026-12-25', $status['next']);
    }

    public function testEarlyWindowLooksAheadToTheComingReadingDate(): void
    {
        // 29.12.: Das Fenster des 31.12. hat begonnen. Ist er schon eingetragen, gilt der 05.01.
        $app = $this->signedInApp('2026-12-29T10:00:00Z');
        self::insertReading($app, '2026-12-31', null);

        $status = AppHarness::json($app->request('GET', '/api/v1/due'));

        self::assertNull($status['open']);
        self::assertSame('2027-01-05', $status['next']);
        self::assertContains('2026-12-25', $status['missed']);
        self::assertNull($status['last_reading']['read_on']);
        self::assertSame(['2026-12-31'], $status['recorded']);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function localDays(): iterable
    {
        yield 'Winter: 23:30 UTC ist schon der nächste Tag' => ['2027-03-14T23:30:00Z', '2027-03-15'];
        yield 'Sommer: 22:30 UTC ist schon der nächste Tag' => ['2027-07-14T22:30:00Z', '2027-07-15'];
        yield 'Sommer: 21:59 UTC ist noch derselbe Tag' => ['2027-07-14T21:59:00Z', '2027-07-14'];
        yield 'Silvester wird Neujahr' => ['2026-12-31T23:00:00Z', '2027-01-01'];
    }

    #[DataProvider('localDays')]
    public function testDayFollowsGermanLocalTime(string $now, string $today): void
    {
        self::assertSame(
            $today,
            AppHarness::json($this->signedInApp($now)->request('GET', '/api/v1/due'))['today'],
        );
    }

    public function testTargetTimeComesFromSettings(): void
    {
        $app = $this->signedInApp('2026-12-26T10:00:00Z');
        $app->pdo->exec("INSERT INTO settings (key, value, updated_at) VALUES ('target_time', '16:30', 'x')");

        self::assertSame('16:30', AppHarness::json($app->request('GET', '/api/v1/due'))['target_time']);
    }
}
