<?php

declare(strict_types=1);

namespace Gradmesser\Settings;

use Gradmesser\Repository\SettingsRepository;
use InvalidArgumentException;
use JsonException;

/**
 * Erinnerungseinstellungen in der Tabelle settings, für alle Geräte gemeinsam.
 */
final class ReminderSetting
{
    public const KEY = 'reminders';

    public function __construct(private readonly SettingsRepository $settings)
    {
    }

    /** Ein unlesbarer gespeicherter Wert fällt auf die Standards zurück, statt Erinnerungen zu stoppen. */
    public function get(): ReminderPreferences
    {
        $stored = $this->settings->get(self::KEY);
        if ($stored === null) {
            return ReminderPreferences::defaults();
        }
        try {
            return self::fromValues(self::withCurrentLead(json_decode($stored, true, 4, JSON_THROW_ON_ERROR)));
        } catch (InvalidArgumentException | JsonException) {
            return ReminderPreferences::defaults();
        }
    }

    /**
     * @throws InvalidArgumentException mit dem Fehlercode als Meldung
     */
    public function set(mixed $values): ReminderPreferences
    {
        $preferences = self::fromValues($values);
        $this->settings->set(self::KEY, json_encode($preferences->toArray(), JSON_THROW_ON_ERROR));

        return $preferences;
    }

    /**
     * Vor dem 15-Minuten-Raster gespeicherte Vorläufe (etwa 10) gelten als 15,
     * damit die übrigen Einstellungen erhalten bleiben.
     */
    private static function withCurrentLead(mixed $values): mixed
    {
        $lead = is_array($values) ? $values['lead_minutes'] ?? null : null;
        if (is_int($lead) && !ReminderPreferences::isValidLead($lead)) {
            $values['lead_minutes'] = ReminderPreferences::DEFAULT_LEAD_MINUTES;
        }

        return $values;
    }

    private static function fromValues(mixed $values): ReminderPreferences
    {
        if (
            !is_array($values)
            || !is_bool($values['before_enabled'] ?? null)
            || !is_bool($values['after_enabled'] ?? null)
        ) {
            throw new InvalidArgumentException('reminders_invalid');
        }
        $lead = $values['lead_minutes'] ?? null;
        $after = $values['after_time'] ?? null;
        if (!is_int($lead)) {
            throw new InvalidArgumentException('reminder_lead_invalid');
        }
        if (!is_string($after)) {
            throw new InvalidArgumentException('reminder_after_time_invalid');
        }

        return new ReminderPreferences($values['before_enabled'], $values['after_enabled'], $lead, $after);
    }
}
