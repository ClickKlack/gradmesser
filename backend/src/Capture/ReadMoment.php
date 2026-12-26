<?php

declare(strict_types=1);

namespace Gradmesser\Capture;

/**
 * Echter Zeitpunkt der Ablesung vor Ort, in deutscher Ortszeit (SPEC 4 und 5.2).
 *
 * Datum und Uhrzeit sind beide gesetzt oder beide NULL („Weiß ich nicht“). Der
 * Stichtag ist davon getrennt: Er sagt, für welchen Tag die Werte gelten.
 */
final readonly class ReadMoment
{
    private function __construct(public ?string $date, public ?string $time)
    {
    }

    public static function unknown(): self
    {
        return new self(null, null);
    }

    public static function of(?string $date, ?string $time): self
    {
        if ($date === null && $time === null) {
            return self::unknown();
        }
        $valid = $date !== null && $time !== null && self::isDate($date)
            && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time) === 1;
        if (!$valid) {
            throw new CaptureException(CaptureException::INVALID_TIME);
        }

        return new self($date, $time);
    }

    public function isKnown(): bool
    {
        return $this->date !== null;
    }

    private static function isDate(string $date): bool
    {
        $parts = sscanf($date, '%4d-%2d-%2d');

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1
            && is_array($parts) && checkdate((int) $parts[1], (int) $parts[2], (int) $parts[0]);
    }
}
