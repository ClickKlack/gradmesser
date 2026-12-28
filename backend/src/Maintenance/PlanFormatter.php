<?php

declare(strict_types=1);

namespace Gradmesser\Maintenance;

/**
 * Zeigt einen geprüften Plan als Vorher/Nachher-Liste (SPEC 13.8). Diese Liste ist
 * die Grundlage der Freigabe, deshalb steht jede geänderte Angabe einzeln darin.
 */
final class PlanFormatter
{
    private const ACTIONS = ['create' => 'anlegen', 'update' => 'ändern', 'delete' => 'löschen', 'set' => 'ändern'];
    private const TENTHS = ['current_tenths', 'min_tenths', 'max_tenths'];

    /**
     * @param array<mixed> $plan Antwort von bin/maintenance plan
     */
    public static function render(array $plan): string
    {
        $lines = [
            'Plan ' . self::text($plan['hash'] ?? null) . ', gültig bis ' . self::text($plan['expires_at'] ?? null),
            'Begründung: ' . self::text($plan['reason'] ?? null),
            '',
        ];
        $changes = is_array($plan['changes'] ?? null) ? $plan['changes'] : [];
        foreach ($changes as $change) {
            array_push($lines, ...self::change(is_array($change) ? $change : []));
        }
        $warnings = is_array($plan['warnings'] ?? null) ? $plan['warnings'] : [];
        $lines[] = '';
        $lines[] = $warnings === [] ? 'Warnungen: keine' : 'Warnungen:';
        foreach ($warnings as $warning) {
            $lines[] = '  ' . self::warning(is_array($warning) ? $warning : []);
        }

        return implode("\n", $lines) . "\n";
    }

    /**
     * @param array<mixed> $change
     * @return list<string>
     */
    private static function change(array $change): array
    {
        $target = self::text($change['target'] ?? null);
        $action = self::ACTIONS[self::text($change['action'] ?? null)] ?? '?';
        $before = $change['before'] ?? null;
        $after = $change['after'] ?? null;
        if (($change['kind'] ?? null) === 'setting') {
            return ["Einstellung {$target}: " . self::value($before) . ' → ' . self::value($after)];
        }
        $lines = ["Ablesung {$target}: {$action}"];
        $before = is_array($before) ? $before : [];
        $after = is_array($after) ? $after : [];
        foreach (array_unique([...array_keys($before), ...array_keys($after)]) as $field) {
            $old = $before[$field] ?? null;
            $new = $after[$field] ?? null;
            if ($old !== $new) {
                $lines[] = sprintf('  %-15s %s → %s', $field, self::field($field, $old), self::field($field, $new));
            }
        }

        return $lines;
    }

    /**
     * @param array<mixed> $warning
     */
    private static function warning(array $warning): string
    {
        $text = self::text($warning['target'] ?? null) . ': ' . self::text($warning['code'] ?? null);
        if (is_string($warning['field'] ?? null)) {
            $text .= ' (' . $warning['field'];
            $limit = $warning['limit_tenths'] ?? null;
            $text .= is_int($limit) ? ', Grenze ' . self::degrees($limit) : '';
            $text .= ')';
        }

        return $text;
    }

    private static function field(int|string $field, mixed $value): string
    {
        return in_array($field, self::TENTHS, true) && is_int($value) ? self::degrees($value) : self::value($value);
    }

    /** Wie in der App: Komma, eine Nachkommastelle, echtes Minuszeichen. */
    private static function degrees(int $tenths): string
    {
        $text = number_format(abs($tenths) / 10, 1, ',', '');

        return ($tenths < 0 ? '−' : '') . $text . ' °C';
    }

    private static function value(mixed $value): string
    {
        return match (true) {
            $value === null => '–',
            is_string($value) => '„' . str_replace("\n", ' ⏎ ', $value) . '“',
            is_scalar($value) => (string) $value,
            default => '?',
        };
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? (string) $value : '?';
    }
}
