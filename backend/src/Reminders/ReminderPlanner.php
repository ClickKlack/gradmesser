<?php

declare(strict_types=1);

namespace Gradmesser\Reminders;

use DateTimeImmutable;
use DateTimeZone;
use Gradmesser\Bootstrap;
use Gradmesser\Calendar\ReadingDate;
use Gradmesser\Calendar\TargetTime;
use Gradmesser\Push\PushMessage;
use Gradmesser\Settings\ReminderPreferences;

/**
 * Welche Erinnerungen jetzt fällig sind (SPEC 5.7, 9a). Immer in Berliner
 * Ortszeit, unabhängig von der Zeitzone des Servers.
 *
 * - before: von der Ablesezeit minus Vorlauf bis zur Ablesezeit
 * - after: von der eingestellten Uhrzeit, frühestens der Ablesezeit, bis 21:00 Uhr
 *
 * Verpasste Erinnerungen werden nicht nachgeholt: Nach dem Fenster ist nichts mehr fällig.
 */
final class ReminderPlanner
{
    public const AFTER_END = '21:00';

    /**
     * @return list<DueReminder>
     */
    public function due(DateTimeImmutable $now, TargetTime $target, ReminderPreferences $preferences): array
    {
        $local = $now->setTimezone(new DateTimeZone(Bootstrap::TIMEZONE));
        $year = (int) $local->format('Y');
        $month = (int) $local->format('n');
        if (ReadingDate::slotForDay($year, $month, (int) $local->format('j')) === null) {
            return [];
        }
        $date = $local->format('Y-m-d');
        $targetAt = self::at($local, $target->toString());
        $due = [];
        if ($preferences->beforeEnabled) {
            $from = $targetAt->modify(sprintf('-%d minutes', $preferences->leadMinutes));
            if ($local >= $from && $local < $targetAt) {
                $due[] = new DueReminder(PushMessage::BEFORE, $date, $targetAt, self::minutesUntil($local, $targetAt));
            }
        }
        if ($preferences->afterEnabled) {
            $from = max(self::at($local, $preferences->afterTime), $targetAt);
            $until = self::at($local, self::AFTER_END);
            if ($local >= $from && $local < $until) {
                $due[] = new DueReminder(PushMessage::AFTER, $date, $until, null);
            }
        }

        return $due;
    }

    /** Für den Text: Liegt die Ablesezeit zwischen zwei Cronläufen, stimmt nur die echte Restzeit. */
    private static function minutesUntil(DateTimeImmutable $now, DateTimeImmutable $target): int
    {
        return intdiv($target->getTimestamp() - $now->getTimestamp() + 59, 60);
    }

    private static function at(DateTimeImmutable $local, string $time): DateTimeImmutable
    {
        [$hour, $minute] = array_map('intval', explode(':', $time));

        return $local->setTime($hour, $minute);
    }
}
