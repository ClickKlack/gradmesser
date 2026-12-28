<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Maintenance;

use Gradmesser\Maintenance\MaintenanceException;
use Gradmesser\Maintenance\ReadRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ReadRequestTest extends TestCase
{
    public function testResourceAloneUsesDefaults(): void
    {
        $request = ReadRequest::fromArguments(['readings']);

        self::assertSame(
            ['readings', null, null, 100],
            [$request->resource, $request->from, $request->to, $request->limit],
        );
    }

    public function testTakesPeriodAndLimit(): void
    {
        $request = ReadRequest::fromArguments(['history', '--limit=1000', '--to=2024-02-29', '--from=2024-02-29']);

        self::assertSame(['2024-02-29', '2024-02-29', 1000], [$request->from, $request->to, $request->limit]);
    }

    /**
     * @return iterable<string, array{list<string>, string}>
     */
    public static function invalidArguments(): iterable
    {
        yield 'ohne Bereich' => [[], 'Bereich fehlt oder ist unbekannt'];
        yield 'unbekannter Bereich' => [['users'], 'Erlaubt: status, readings'];
        yield 'kein Kalendertag' => [['readings', '--from=2026-02-29'], '--from braucht ein Datum'];
        yield 'falsches Format' => [['readings', '--to=28.12.2026'], '--to braucht ein Datum'];
        yield 'verkehrter Zeitraum' => [['readings', '--from=2026-12-31', '--to=2026-01-01'], '--from liegt nach --to'];
        yield 'Anzahl null' => [['readings', '--limit=0'], '--limit braucht eine Zahl von 1 bis 1000'];
        yield 'Anzahl zu groß' => [['readings', '--limit=1001'], '--limit braucht'];
        yield 'Anzahl negativ' => [['readings', '--limit=-5'], '--limit braucht'];
        yield 'unbekannte Angabe' => [['readings', '--sql=SELECT 1'], 'Unbekannte oder doppelte Angabe: --sql='];
        yield 'doppelte Angabe' => [['readings', '--limit=5', '--limit=6'], 'doppelte Angabe: --limit=6'];
    }

    /**
     * @param list<string> $arguments
     */
    #[DataProvider('invalidArguments')]
    public function testRejectsInvalidArguments(array $arguments, string $message): void
    {
        $this->expectException(MaintenanceException::class);
        $this->expectExceptionMessage($message);

        ReadRequest::fromArguments($arguments);
    }
}
