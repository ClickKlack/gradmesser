<?php

declare(strict_types=1);

namespace Gradmesser\Capture;

/**
 * Die drei Messgrößen einer Ablesung in Zehntelgrad. NULL heißt „Wert fehlt“, nie 0.
 */
final readonly class ReadingValues
{
    public const FIELDS = ['current', 'min', 'max'];

    public function __construct(
        public ?int $currentTenths,
        public ?int $minTenths,
        public ?int $maxTenths,
    ) {
    }

    public function isEmpty(): bool
    {
        return $this->currentTenths === null && $this->minTenths === null && $this->maxTenths === null;
    }

    /**
     * @param 'current'|'min'|'max' $field
     */
    public function get(string $field): ?int
    {
        return match ($field) {
            'current' => $this->currentTenths,
            'min' => $this->minTenths,
            'max' => $this->maxTenths,
        };
    }
}
