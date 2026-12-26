<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Database;

use DateTimeImmutable;
use Gradmesser\Clock\SystemClock;
use Gradmesser\Database\Timestamp;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TimestampTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function times(): iterable
    {
        yield 'Winterzeit' => ['2026-12-20 17:00:00 Europe/Berlin', '2026-12-20T16:00:00Z'];
        yield 'Sommerzeit' => ['2026-07-20 17:00:00 Europe/Berlin', '2026-07-20T15:00:00Z'];
        yield 'Jahreswechsel' => ['2027-01-01 00:30:00 Europe/Berlin', '2026-12-31T23:30:00Z'];
        yield 'doppelte Stunde, erste' => ['2026-10-25 02:30:00 +02:00', '2026-10-25T00:30:00Z'];
        yield 'doppelte Stunde, zweite' => ['2026-10-25 02:30:00 +01:00', '2026-10-25T01:30:00Z'];
        yield 'schon UTC' => ['2028-02-29 12:00:00 UTC', '2028-02-29T12:00:00Z'];
    }

    #[DataProvider('times')]
    public function testFormatsInUtc(string $time, string $expected): void
    {
        self::assertSame($expected, Timestamp::format(new DateTimeImmutable($time)));
    }

    public function testSystemClockUsesBerlinTime(): void
    {
        $before = time();
        $now = (new SystemClock())->now();

        self::assertSame('Europe/Berlin', $now->getTimezone()->getName());
        self::assertGreaterThanOrEqual($before, $now->getTimestamp());
    }
}
