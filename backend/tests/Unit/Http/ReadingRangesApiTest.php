<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Http;

use Gradmesser\Auth\Role;
use Gradmesser\Tests\Support\AppHarness;
use PHPUnit\Framework\TestCase;

final class ReadingRangesApiTest extends TestCase
{
    public function testListsRangesPerReadingDateAcrossYears(): void
    {
        $app = new AppHarness();
        $app->createUser('Sohn', Role::Admin, 'ein-langes-testpasswort');
        $app->request('POST', '/api/v1/session', ['password' => 'ein-langes-testpasswort', 'label' => 'PC']);
        $app->pdo->exec("INSERT INTO readings (reading_date, year, month, slot, current_tenths, min_tenths,
            max_tenths, source, created_at, updated_at) VALUES
            ('2000-02-29', 2000, 2, 6, 20, NULL, 50, 'import', 'x', 'x'),
            ('2001-02-28', 2001, 2, 6, -30, -60, 40, 'import', 'x', 'x'),
            ('2001-12-20', 2001, 12, 4, NULL, 5, NULL, 'import', 'x', 'x')");

        self::assertSame(
            ['ranges' => [
                ['month' => 2, 'slot' => 6, 'current' => [-30, 20], 'min' => [-60, -60], 'max' => [40, 50]],
                ['month' => 12, 'slot' => 4, 'current' => null, 'min' => [5, 5], 'max' => null],
            ]],
            AppHarness::json($app->request('GET', '/api/v1/readings/ranges')),
        );
    }

    public function testEmptyDatabaseAndSignedOutDevice(): void
    {
        $app = new AppHarness();
        self::assertSame(401, $app->request('GET', '/api/v1/readings/ranges')->getStatusCode());

        $app->createUser('Sohn', Role::Admin, 'ein-langes-testpasswort');
        $app->request('POST', '/api/v1/session', ['password' => 'ein-langes-testpasswort', 'label' => 'PC']);
        self::assertSame(['ranges' => []], AppHarness::json($app->request('GET', '/api/v1/readings/ranges')));
    }
}
