<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Repository;

use Gradmesser\Repository\SettingsRepository;
use Gradmesser\Tests\Support\FixedClock;
use Gradmesser\Tests\Support\TestDatabase;
use PDO;
use PHPUnit\Framework\TestCase;

final class SettingsRepositoryTest extends TestCase
{
    private PDO $pdo;
    private FixedClock $clock;
    private SettingsRepository $settings;

    protected function setUp(): void
    {
        $this->pdo = TestDatabase::create();
        $this->clock = FixedClock::at('2027-03-14T15:00:00Z');
        $this->settings = new SettingsRepository($this->pdo, $this->clock);
    }

    public function testReadsStoredValueAndNullForMissingKey(): void
    {
        $this->pdo->exec("INSERT INTO settings (key, value, updated_at) VALUES ('target_time', '16:30', 'x')");

        self::assertSame('16:30', $this->settings->get('target_time'));
        self::assertNull($this->settings->get('unbekannt'));
    }

    public function testEmptyValueStaysEmptyString(): void
    {
        $this->settings->set('leer', '');

        self::assertSame('', $this->settings->get('leer'));
    }

    public function testSetInsertsAndOverwritesWithTimestamp(): void
    {
        $this->settings->set('target_time', '16:30');
        $this->clock->advance('+1 hour');
        $this->settings->set('target_time', '17:15');

        $statement = $this->pdo->prepare('SELECT key, value, updated_at FROM settings');
        $statement->execute();
        self::assertSame(
            [['key' => 'target_time', 'value' => '17:15', 'updated_at' => '2027-03-14T16:00:00Z']],
            $statement->fetchAll(),
        );
    }
}
