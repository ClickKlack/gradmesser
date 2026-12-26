<?php

declare(strict_types=1);

namespace Gradmesser\Capture;

use RuntimeException;

/**
 * Speichern abgelehnt. Der englische Code geht an die Oberfläche, die den deutschen
 * Text dazu kennt (SPEC 12). $details enthält etwa Warnungen oder den Serverstand.
 */
final class CaptureException extends RuntimeException
{
    public const INVALID_REQUEST = 'invalid_request';
    public const INVALID_DATE = 'invalid_date';
    public const FUTURE_DATE = 'future_date';
    public const INVALID_TIME = 'invalid_time';
    public const READ_ON_OUTSIDE_WINDOW = 'read_on_outside_window';
    public const VALUES_MISSING = 'values_missing';
    public const VALUE_OUT_OF_RANGE = 'value_out_of_range';
    public const CONFIRMATION_REQUIRED = 'confirmation_required';

    /**
     * @param array<string, mixed> $details
     */
    public function __construct(public readonly string $errorCode, public readonly array $details = [])
    {
        parent::__construct($errorCode);
    }
}
