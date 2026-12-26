<?php

declare(strict_types=1);

namespace Gradmesser\Settings;

use Gradmesser\Calendar\TargetTime;
use Gradmesser\Repository\SettingsRepository;
use InvalidArgumentException;

/**
 * Richtwert für die Ablesezeit, in den Einstellungen änderbar, Standard 17:00 (SPEC 5.1).
 */
final class TargetTimeSetting
{
    public const KEY = 'target_time';

    public function __construct(private readonly SettingsRepository $settings)
    {
    }

    public function get(): TargetTime
    {
        return TargetTime::fromString($this->settings->get(self::KEY) ?? TargetTime::DEFAULT);
    }

    /**
     * @throws InvalidArgumentException bei einer Zeit, die nicht HH:MM ist
     */
    public function set(string $time): TargetTime
    {
        $target = TargetTime::fromString($time);
        $this->settings->set(self::KEY, $target->toString());

        return $target;
    }
}
