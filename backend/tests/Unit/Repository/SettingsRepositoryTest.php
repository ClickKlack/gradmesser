<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Repository;

use Gradmesser\Repository\SettingsRepository;
use Gradmesser\Tests\Support\TestDatabase;
use PHPUnit\Framework\TestCase;

final class SettingsRepositoryTest extends TestCase
{
    public function testReadsStoredValueAndNullForMissingKey(): void
    {
        $pdo = TestDatabase::create();
        $pdo->exec("INSERT INTO settings (key, value, updated_at) VALUES ('target_time', '16:30', 'x')");
        $settings = new SettingsRepository($pdo);

        self::assertSame('16:30', $settings->get('target_time'));
        self::assertNull($settings->get('unbekannt'));
    }

    public function testEmptyValueStaysEmptyString(): void
    {
        $pdo = TestDatabase::create();
        $pdo->exec("INSERT INTO settings (key, value, updated_at) VALUES ('leer', '', 'x')");

        self::assertSame('', (new SettingsRepository($pdo))->get('leer'));
    }
}
