<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Backup;

use Gradmesser\Backup\BackupCatalog;
use Gradmesser\Backup\BackupException;
use Gradmesser\Tests\Support\TemporaryDirectory;
use PHPUnit\Framework\TestCase;

final class BackupCatalogTest extends TestCase
{
    private TemporaryDirectory $directory;
    private BackupCatalog $catalog;

    protected function setUp(): void
    {
        $this->directory = new TemporaryDirectory();
        $this->catalog = new BackupCatalog($this->directory->path . '/');
    }

    protected function tearDown(): void
    {
        $this->directory->remove();
    }

    private function file(string $name, string $modified, string $content = 'abc'): void
    {
        $this->directory->write($name, $content);
        touch($this->directory->path . '/' . $name, (int) strtotime($modified));
    }

    public function testListsOnlyBackupsNewestFirst(): void
    {
        $this->file('gradmesser-2026-12-27.sqlite', '2026-12-27T02:00:00Z', '12345');
        $this->file('gradmesser-deploy-2026-12-28-185431.sqlite', '2026-12-28T17:54:31Z');
        $this->file('gradmesser-maintenance-2026-12-28-182936.sqlite', '2026-12-28T17:29:36Z');
        $this->file('gradmesser-2026-12-28.sqlite', '2026-12-28T17:29:36Z');
        $this->file('gradmesser.sqlite', '2026-12-29T00:00:00Z');
        $this->file('gradmesser-2026-12-26.sqlite.tmp', '2026-12-29T00:00:00Z');
        mkdir($this->directory->path . '/gradmesser-2026-12-25.sqlite');

        self::assertSame(
            [
                ['name' => 'gradmesser-deploy-2026-12-28-185431.sqlite', 'kind' => 'deploy', 'size_bytes' => 3,
                    'modified' => '2026-12-28T17:54:31Z'],
                ['name' => 'gradmesser-maintenance-2026-12-28-182936.sqlite', 'kind' => 'maintenance',
                    'size_bytes' => 3, 'modified' => '2026-12-28T17:29:36Z'],
                ['name' => 'gradmesser-2026-12-28.sqlite', 'kind' => 'daily', 'size_bytes' => 3,
                    'modified' => '2026-12-28T17:29:36Z'],
                ['name' => 'gradmesser-2026-12-27.sqlite', 'kind' => 'daily', 'size_bytes' => 5,
                    'modified' => '2026-12-27T02:00:00Z'],
            ],
            $this->catalog->entries(null, null, 100),
        );
    }

    public function testFiltersByDayAndLimits(): void
    {
        $this->file('gradmesser-2026-12-26.sqlite', '2026-12-26T23:59:59Z');
        $this->file('gradmesser-2026-12-27.sqlite', '2026-12-27T00:00:00Z');
        $this->file('gradmesser-2026-12-28.sqlite', '2026-12-28T23:59:59Z');
        $this->file('gradmesser-2026-12-29.sqlite', '2026-12-29T00:00:00Z');

        $names = static fn (array $entries): array => array_column($entries, 'name');

        self::assertSame(
            ['gradmesser-2026-12-28.sqlite', 'gradmesser-2026-12-27.sqlite'],
            $names($this->catalog->entries('2026-12-27', '2026-12-28', 10)),
        );
        self::assertSame(['gradmesser-2026-12-29.sqlite'], $names($this->catalog->entries(null, null, 1)));
        self::assertSame([], $this->catalog->entries('2027-01-01', null, 10));
    }

    public function testPathOnlyForExistingBackups(): void
    {
        $this->file('gradmesser-2026-12-27.sqlite', '2026-12-27T02:00:00Z');
        $this->directory->write('config.php', '<?php');

        self::assertSame(
            $this->directory->path . '/gradmesser-2026-12-27.sqlite',
            $this->catalog->path('gradmesser-2026-12-27.sqlite'),
        );
        foreach (['gradmesser-2026-12-28.sqlite', 'config.php', '../gradmesser-2026-12-27.sqlite'] as $name) {
            try {
                $this->catalog->path($name);
                self::fail('Ausnahme erwartet: ' . $name);
            } catch (BackupException $exception) {
                self::assertSame('Keine Sicherung: ' . $name, $exception->getMessage());
            }
        }
    }

    public function testMissingDirectoryIsReported(): void
    {
        foreach ([null, $this->directory->path . '/fehlt'] as $directory) {
            try {
                (new BackupCatalog($directory))->entries(null, null, 1);
                self::fail('Ausnahme erwartet');
            } catch (BackupException $exception) {
                self::assertStringContainsString('backup_path', $exception->getMessage());
            }
        }
    }
}
