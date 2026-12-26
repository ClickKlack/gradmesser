<?php

declare(strict_types=1);

namespace Gradmesser\Environment;

/**
 * Ergebnis eines einzelnen Punkts der Umgebungsprüfung.
 */
final class CheckResult
{
    public const OK = 'ok';
    public const FAILED = 'failed';
    /** Lässt sich hier nicht prüfen oder gehört zu einer späteren Etappe. */
    public const SKIPPED = 'skipped';

    private function __construct(
        public readonly string $label,
        public readonly string $status,
        public readonly string $detail,
    ) {
    }

    public static function ok(string $label, string $detail = ''): self
    {
        return new self($label, self::OK, $detail);
    }

    public static function failed(string $label, string $detail): self
    {
        return new self($label, self::FAILED, $detail);
    }

    public static function skipped(string $label, string $detail): self
    {
        return new self($label, self::SKIPPED, $detail);
    }

    public function line(): string
    {
        $mark = match ($this->status) {
            self::OK => '✓',
            self::FAILED => '✗',
            default => '–',
        };

        return trim($mark . ' ' . $this->label . ($this->detail !== '' ? ': ' . $this->detail : ''));
    }
}
