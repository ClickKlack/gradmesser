<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Maintenance;

use Gradmesser\Maintenance\LogTail;
use Gradmesser\Tests\Support\TemporaryDirectory;
use PHPUnit\Framework\TestCase;

final class LogTailTest extends TestCase
{
    private TemporaryDirectory $directory;

    protected function setUp(): void
    {
        $this->directory = new TemporaryDirectory();
    }

    protected function tearDown(): void
    {
        $this->directory->remove();
    }

    public function testMissingLogMeansNoLines(): void
    {
        self::assertSame([], (new LogTail($this->directory->path . '/fehlt.log'))->lines(null, null, 10));
    }

    public function testNewestLinesWithinPeriodOldestFirst(): void
    {
        $file = $this->directory->write('gradmesser.log', implode("\n", [
            '[2026-12-26T23:59:59.000000+01:00] gradmesser.INFO: alt',
            '[2026-12-27T08:00:00.000000+01:00] gradmesser.INFO: eins',
            '',
            '[2026-12-27T09:00:00.000000+01:00] gradmesser.ERROR: zwei',
            '[2026-12-28T00:00:00.000000+01:00] gradmesser.INFO: neu',
        ]) . "\n");
        $tail = new LogTail($file);

        self::assertSame(
            [
                '[2026-12-27T08:00:00.000000+01:00] gradmesser.INFO: eins',
                '[2026-12-27T09:00:00.000000+01:00] gradmesser.ERROR: zwei',
            ],
            $tail->lines('2026-12-27', '2026-12-27', 10),
        );
        self::assertSame(['[2026-12-28T00:00:00.000000+01:00] gradmesser.INFO: neu'], $tail->lines(null, null, 1));
    }
}
