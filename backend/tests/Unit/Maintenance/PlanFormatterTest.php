<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Maintenance;

use Gradmesser\Maintenance\PlanFormatter;
use PHPUnit\Framework\TestCase;

final class PlanFormatterTest extends TestCase
{
    public function testListsEveryChangedFieldBeforeAndAfter(): void
    {
        $empty = ['current_tenths' => null, 'min_tenths' => null, 'max_tenths' => null, 'read_on' => null,
            'reading_time' => null, 'note' => null];
        $plan = [
            'hash' => 'abcdef0123456789',
            'reason' => 'Tippfehler',
            'expires_at' => '2026-12-28 12:00',
            'changes' => [
                ['kind' => 'reading', 'target' => '2026-12-25', 'action' => 'update',
                    'before' => ['current_tenths' => 15, 'min_tenths' => -5] + $empty,
                    'after' => ['current_tenths' => 0, 'min_tenths' => -5, 'note' => "zwei\nZeilen"] + $empty],
                ['kind' => 'reading', 'target' => '2026-12-20', 'action' => 'delete',
                    'before' => ['max_tenths' => -12] + $empty, 'after' => null],
                ['kind' => 'reading', 'target' => '2026-12-15', 'action' => 'create', 'before' => null,
                    'after' => ['current_tenths' => 300, 'read_on' => '2026-12-15', 'reading_time' => '17:00']
                        + $empty],
                ['kind' => 'setting', 'target' => 'target_time', 'action' => 'set', 'before' => null,
                    'after' => '18:00'],
            ],
            'warnings' => [
                ['target' => '2026-12-15', 'code' => 'outside_range', 'field' => 'current', 'limit_tenths' => -5],
                ['target' => '2026-12-15', 'code' => 'min_above_max', 'field' => null, 'limit_tenths' => null],
                ['target' => '2026-12-15', 'code' => 'read_on_outside_window', 'field' => 'read_on',
                    'limit_tenths' => null],
            ],
        ];

        self::assertSame(
            "Plan abcdef0123456789, gültig bis 2026-12-28 12:00\n"
            . "Begründung: Tippfehler\n"
            . "\n"
            . "Ablesung 2026-12-25: ändern\n"
            . "  current_tenths  1,5 °C → 0,0 °C\n"
            . "  note            – → „zwei ⏎ Zeilen“\n"
            . "Ablesung 2026-12-20: löschen\n"
            . "  max_tenths      −1,2 °C → –\n"
            . "Ablesung 2026-12-15: anlegen\n"
            . "  current_tenths  – → 30,0 °C\n"
            . "  read_on         – → „2026-12-15“\n"
            . "  reading_time    – → „17:00“\n"
            . "Einstellung target_time: – → „18:00“\n"
            . "\n"
            . "Warnungen:\n"
            . "  2026-12-15: outside_range (current, Grenze −0,5 °C)\n"
            . "  2026-12-15: min_above_max\n"
            . "  2026-12-15: read_on_outside_window (read_on)\n",
            PlanFormatter::render($plan),
        );
    }

    public function testSurvivesAnIncompleteAnswer(): void
    {
        self::assertSame(
            "Plan ?, gültig bis ?\nBegründung: ?\n\nAblesung ?: ?\n  x               „[]“ → ?\nAblesung ?: ?\n"
            . "\nWarnungen:\n  ?: ?\n",
            PlanFormatter::render([
                'changes' => [['before' => ['x' => '[]'], 'after' => ['x' => [1]]], 'kaputt'],
                'warnings' => ['kaputt'],
            ]),
        );
        self::assertStringEndsWith("Warnungen: keine\n", PlanFormatter::render([]));
    }
}
