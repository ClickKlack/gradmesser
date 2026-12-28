<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Maintenance;

use Gradmesser\Maintenance\TableFormatter;
use PHPUnit\Framework\TestCase;

final class TableFormatterTest extends TestCase
{
    public function testEmptyAnswer(): void
    {
        self::assertSame("Keine Einträge.\n", TableFormatter::render([]));
    }

    public function testRowsAsAlignedTableWithFullValues(): void
    {
        $output = TableFormatter::render([
            ['reading_date' => '2026-12-28', 'current_tenths' => -5, 'note' => "Frost\nam Fenster", 'ok' => true],
            ['reading_date' => '2026-12-27', 'current_tenths' => null, 'note' => 'Glätte', 'ok' => false],
        ]);

        self::assertSame(
            "reading_date  current_tenths  note                ok\n"
            . "------------  --------------  ------------------  ----\n"
            . "2026-12-28    -5              Frost ⏎ am Fenster  ja\n"
            . "2026-12-27    –               Glätte              nein\n",
            $output,
        );
    }

    public function testStatusAsPairsWithNestedValuesAsJson(): void
    {
        self::assertSame(
            "version             0.10.0\npending_migrations  [\"0006_next\"]\nupdating            nein\n",
            TableFormatter::render(['version' => '0.10.0', 'pending_migrations' => ['0006_next'], 'updating' => false]),
        );
    }

    public function testLogLinesAsTheyAre(): void
    {
        self::assertSame(
            "[2026-12-28] eins\n[2026-12-28] zwei\n",
            TableFormatter::render(['[2026-12-28] eins', '[2026-12-28] zwei']),
        );
    }

    public function testUnencodableAndUnknownValues(): void
    {
        $output = TableFormatter::render(['kaputt' => ["\xB1"], 'objekt' => new \stdClass()]);

        self::assertSame("kaputt  ?\nobjekt  ?\n", $output);
    }
}
