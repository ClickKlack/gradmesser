<?php

declare(strict_types=1);

namespace Gradmesser\Statistics;

/**
 * Die drei Messgrößen (SPEC 7.1) in fester Reihenfolge.
 */
final class Fields
{
    /** @var list<'current'|'min'|'max'> */
    public const ALL = ['current', 'min', 'max'];
}
