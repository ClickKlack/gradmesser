<?php

declare(strict_types=1);

namespace Gradmesser\Plausibility;

use Gradmesser\Capture\ReadingValues;

/**
 * Bisherige Spanne je Messgröße an einem Stichtag über alle anderen Jahre.
 */
final readonly class KnownRange
{
    /**
     * @param array<string, array{int, int}> $limits Messgröße => [tiefster, höchster]
     */
    private function __construct(private array $limits)
    {
    }

    /**
     * @param iterable<ReadingValues> $readings
     */
    public static function from(iterable $readings): self
    {
        $limits = [];
        foreach ($readings as $reading) {
            foreach (ReadingValues::FIELDS as $field) {
                $value = $reading->get($field);
                if ($value === null) {
                    continue;
                }
                [$low, $high] = $limits[$field] ?? [$value, $value];
                $limits[$field] = [min($low, $value), max($high, $value)];
            }
        }

        return new self($limits);
    }

    /**
     * @return array{int, int}|null
     */
    public function of(string $field): ?array
    {
        return $this->limits[$field] ?? null;
    }
}
