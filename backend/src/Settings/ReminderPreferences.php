<?php

declare(strict_types=1);

namespace Gradmesser\Settings;

use InvalidArgumentException;

/**
 * Einstellungen der Erinnerungen (SPEC 5.7): beide einzeln abschaltbar,
 * Vorlauf und Uhrzeit der zweiten einstellbar.
 */
final readonly class ReminderPreferences
{
    public const DEFAULT_LEAD_MINUTES = 15;
    public const DEFAULT_AFTER_TIME = '19:00';
    public const MIN_LEAD_MINUTES = 15;
    public const MAX_LEAD_MINUTES = 60;
    /** Takt des Crons (SPEC 9a): Nur so liegt immer ein Lauf im Fenster vor der Ablesezeit. */
    public const LEAD_STEP_MINUTES = 15;
    /** Die zweite Erinnerung braucht vor 21:00 Uhr noch etwas Zeit (SPEC 5.7). */
    public const EARLIEST_AFTER_TIME = '12:00';
    public const LATEST_AFTER_TIME = '20:45';

    public function __construct(
        public bool $beforeEnabled,
        public bool $afterEnabled,
        public int $leadMinutes,
        public string $afterTime,
    ) {
        if (!self::isValidLead($leadMinutes)) {
            throw new InvalidArgumentException('reminder_lead_invalid');
        }
        if (
            preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $afterTime) !== 1
            || $afterTime < self::EARLIEST_AFTER_TIME
            || $afterTime > self::LATEST_AFTER_TIME
        ) {
            throw new InvalidArgumentException('reminder_after_time_invalid');
        }
    }

    public static function isValidLead(int $leadMinutes): bool
    {
        return $leadMinutes >= self::MIN_LEAD_MINUTES
            && $leadMinutes <= self::MAX_LEAD_MINUTES
            && $leadMinutes % self::LEAD_STEP_MINUTES === 0;
    }

    public static function defaults(): self
    {
        return new self(true, true, self::DEFAULT_LEAD_MINUTES, self::DEFAULT_AFTER_TIME);
    }

    /**
     * @return array{before_enabled: bool, after_enabled: bool, lead_minutes: int, after_time: string}
     */
    public function toArray(): array
    {
        return [
            'before_enabled' => $this->beforeEnabled,
            'after_enabled' => $this->afterEnabled,
            'lead_minutes' => $this->leadMinutes,
            'after_time' => $this->afterTime,
        ];
    }
}
