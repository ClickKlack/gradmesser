<?php

declare(strict_types=1);

namespace Gradmesser\Plausibility;

/**
 * Hinweis auf einen möglichen Tippfehler. Die Oberfläche kennt den deutschen Text
 * zum Code und fragt nach (SPEC 5.3).
 */
final readonly class Warning
{
    public const CURRENT_ABOVE_MAX = 'current_above_max';
    public const CURRENT_BELOW_MIN = 'current_below_min';
    public const MIN_ABOVE_MAX = 'min_above_max';
    public const ABOVE_KNOWN_RANGE = 'above_known_range';
    public const BELOW_KNOWN_RANGE = 'below_known_range';

    /**
     * @param 'current'|'min'|'max'|null $field Betroffene Messgröße bei Abweichungen von der Spanne
     */
    public function __construct(
        public string $code,
        public ?string $field = null,
        public ?int $limitTenths = null,
    ) {
    }

    /**
     * @return array{code: string, field: ?string, limit_tenths: ?int}
     */
    public function toArray(): array
    {
        return ['code' => $this->code, 'field' => $this->field, 'limit_tenths' => $this->limitTenths];
    }
}
