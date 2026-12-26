<?php

declare(strict_types=1);

namespace Gradmesser\Cli;

use Closure;
use DateTimeZone;
use Gradmesser\Bootstrap;
use Gradmesser\Calendar\ReadingDate;
use Gradmesser\Clock\Clock;
use Gradmesser\Push\PushMessage;
use Gradmesser\Push\PushResult;
use Gradmesser\Reminders\ReminderService;
use InvalidArgumentException;

/**
 * Logik von bin/send-reminder: schickt eine Erinnerung sofort an alle Geräte
 * des Ablesers, ohne Zeitfenster. Zum Ausprobieren, auch auf dem Server.
 */
final class SendReminderCommand
{
    public const USAGE = 'Aufruf: bin/send-reminder before|after [--date=JJJJ-MM-TT]';

    /**
     * @param Closure(string): void $write
     */
    public function __construct(
        private readonly ReminderService $reminders,
        private readonly Clock $clock,
        private readonly Closure $write,
    ) {
    }

    /**
     * @param list<string> $arguments ohne Programmnamen
     */
    public function run(array $arguments): int
    {
        $now = $this->clock->now();
        $kind = null;
        $date = $now->setTimezone(new DateTimeZone(Bootstrap::TIMEZONE))->format('Y-m-d');
        foreach ($arguments as $argument) {
            if (in_array($argument, [PushMessage::BEFORE, PushMessage::AFTER], true) && $kind === null) {
                $kind = $argument;
            } elseif (preg_match('/^--date=(\d{4}-\d{2}-\d{2})$/', $argument, $match) === 1) {
                $date = $match[1];
            } else {
                $kind = null;
                break;
            }
        }
        if ($kind === null || !self::isReadingDate($date)) {
            ($this->write)(self::USAGE . "\nDas Datum muss ein Stichtag sein.\n");

            return 2;
        }
        $outcomes = $this->reminders->sendNow($kind, $date, $now);
        if ($outcomes === []) {
            ($this->write)("Kein Gerät des Ablesers hat die Erinnerung eingeschaltet.\n");

            return 1;
        }
        $failed = false;
        foreach ($outcomes as $deviceId => $outcome) {
            $text = match ($outcome->result) {
                PushResult::Sent => 'gesendet',
                PushResult::Expired => 'Anmeldung abgelaufen, entfernt',
                PushResult::Failed => 'fehlgeschlagen: ' . $outcome->reason,
            };
            $failed = $failed || $outcome->result !== PushResult::Sent;
            ($this->write)("Gerät $deviceId: $text\n");
        }

        return $failed ? 1 : 0;
    }

    private static function isReadingDate(string $date): bool
    {
        try {
            ReadingDate::fromDate($date);

            return true;
        } catch (InvalidArgumentException) {
            return false;
        }
    }
}
