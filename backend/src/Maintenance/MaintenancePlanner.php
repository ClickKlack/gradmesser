<?php

declare(strict_types=1);

namespace Gradmesser\Maintenance;

use DateTimeZone;
use Gradmesser\Bootstrap;
use Gradmesser\Calendar\ReadingDate;
use Gradmesser\Calendar\TargetTime;
use Gradmesser\Capture\CaptureException;
use Gradmesser\Capture\ReadingValues;
use Gradmesser\Capture\ReadMoment;
use Gradmesser\Clock\Clock;
use Gradmesser\Plausibility\KnownRange;
use Gradmesser\Plausibility\PlausibilityCheck;
use Gradmesser\Plausibility\Warning;
use Gradmesser\Repository\MaintenancePlanRepository;
use Gradmesser\Repository\MaintenanceWriteRepository;
use Gradmesser\Repository\ReadingRepository;
use Gradmesser\Repository\SettingsRepository;
use Gradmesser\Repository\StoredReading;
use Gradmesser\Settings\ReportRecipientSetting;
use Gradmesser\Settings\TargetTimeSetting;
use InvalidArgumentException;

/**
 * Prüft eine gewünschte Korrektur und legt sie als Plan ab (SPEC 13.8, bin/prod-plan).
 * Fachdaten bleiben dabei unverändert. Der Plan hält für jeden Datensatz den Stand
 * vorher fest; bin/prod-write schreibt nur, wenn dieser Stand noch gilt.
 *
 * Eine Änderung im Plan sieht so aus:
 *   {"reading": "2026-12-27", "set": {"current_tenths": 15}}  ändert oder legt an
 *   {"reading": "2026-12-20", "delete": true}                 löscht
 *   {"setting": "target_time", "value": "17:30"}               null heißt Standardwert
 *
 * @phpstan-type Change array{kind: string, target: string, action: string, version: ?int,
 *     before: array<string, mixed>|string|null, after: array<string, mixed>|string|null}
 */
final class MaintenancePlanner
{
    public const MAX_CHANGES = 50;
    public const VALID_MINUTES = 60;
    public const MAX_REASON = 500;
    public const MAX_NOTE = 1000;
    /** Unkritische Einstellungen, die eine Korrektur ändern darf. */
    public const SETTINGS = [TargetTimeSetting::KEY, ReportRecipientSetting::KEY];

    public function __construct(
        private readonly ReadingRepository $readings,
        private readonly SettingsRepository $settings,
        private readonly MaintenancePlanRepository $plans,
        private readonly Clock $clock,
    ) {
    }

    /**
     * @param array<mixed> $request {"reason": "...", "changes": [...]}
     * @return array{hash: string, reason: string, expires_at: string, changes: list<Change>,
     *     warnings: list<array<string, mixed>>}
     */
    public function plan(array $request): array
    {
        $reason = $request['reason'] ?? null;
        if (!is_string($reason) || trim($reason) === '' || mb_strlen($reason) > self::MAX_REASON) {
            throw new MaintenanceException('Jeder Plan braucht eine Begründung (reason) mit höchstens 500 Zeichen.');
        }
        $requested = $request['changes'] ?? null;
        if (!is_array($requested) || !array_is_list($requested) || $requested === []) {
            throw new MaintenanceException('Der Plan braucht eine Liste von Änderungen (changes).');
        }
        if (count($requested) > self::MAX_CHANGES) {
            throw new MaintenanceException('Ein Plan umfasst höchstens ' . self::MAX_CHANGES . ' Datensätze.');
        }
        $changes = [];
        $warnings = [];
        foreach ($requested as $index => $item) {
            $change = $this->change(is_array($item) ? $item : [], $index + 1);
            $key = $change['kind'] . ':' . $change['target'];
            if (isset($changes[$key])) {
                throw new MaintenanceException('Doppelt im Plan: ' . $change['target']);
            }
            $changes[$key] = $change;
            array_push($warnings, ...$this->warnings($change));
        }

        return $this->store(trim($reason), array_values($changes), $warnings);
    }

    /**
     * Gegenplan zu einem ausgeführten Plan: stellt den Stand vorher wieder her.
     * Er wird wie jeder Plan geprüft und braucht eine eigene Freigabe.
     *
     * @return array{hash: string, reason: string, expires_at: string, changes: list<Change>,
     *     warnings: list<array<string, mixed>>}
     */
    public function revert(string $hash): array
    {
        $plan = $this->plans->find($hash);
        if ($plan === null || $plan['applied_at'] === null) {
            throw new MaintenanceException("Kein ausgeführter Plan {$hash}.");
        }
        $changes = array_map(static fn (array $change): array => match (true) {
            $change['kind'] === 'setting' => ['setting' => $change['target'], 'value' => $change['before']],
            $change['before'] === null => ['reading' => $change['target'], 'delete' => true],
            default => ['reading' => $change['target'], 'set' => $change['before']],
        }, $plan['changes']);
        $reason = mb_substr('Rückgängig: ' . $hash . ' (' . $plan['reason'] . ')', 0, self::MAX_REASON);

        return $this->plan(['reason' => $reason, 'changes' => $changes]);
    }

    /**
     * @param list<Change> $changes
     * @param list<array<string, mixed>> $warnings
     * @return array{hash: string, reason: string, expires_at: string, changes: list<Change>,
     *     warnings: list<array<string, mixed>>}
     */
    private function store(string $reason, array $changes, array $warnings): array
    {
        $now = $this->clock->now();
        $expires = $now->modify('+' . self::VALID_MINUTES . ' minutes');
        $content = json_encode([$reason, $changes, $now->format('U.u')], JSON_THROW_ON_ERROR);
        $hash = substr(hash('sha256', $content), 0, 16);
        $this->plans->store($hash, $changes, $reason, $now, $expires);

        return [
            'hash' => $hash,
            'reason' => $reason,
            'expires_at' => $expires->setTimezone(new DateTimeZone(Bootstrap::TIMEZONE))->format('Y-m-d H:i'),
            'changes' => $changes,
            'warnings' => $warnings,
        ];
    }

    /**
     * @param array<mixed> $item
     * @return Change
     */
    private function change(array $item, int $number): array
    {
        if (isset($item['reading']) && is_string($item['reading'])) {
            return $this->readingChange($item['reading'], $item, $number);
        }
        if (isset($item['setting']) && is_string($item['setting']) && array_key_exists('value', $item)) {
            return $this->settingChange($item['setting'], $item['value']);
        }
        throw new MaintenanceException("Änderung {$number}: braucht \"reading\" mit \"set\" oder \"delete\", "
            . 'oder "setting" mit "value".');
    }

    /**
     * @param array<mixed> $item
     * @return Change
     */
    private function readingChange(string $dateText, array $item, int $number): array
    {
        $date = $this->readingDate($dateText);
        $existing = $this->readings->findByDate($date->toDateString());
        $before = $existing === null ? null : self::fields($existing);
        if (($item['delete'] ?? null) === true && !array_key_exists('set', $item)) {
            if ($existing === null) {
                throw new MaintenanceException("{$dateText}: Es gibt keine Ablesung zum Löschen.");
            }

            return self::readingResult($dateText, 'delete', $existing, $before, null);
        }
        $set = $item['set'] ?? null;
        if (!is_array($set) || $set === [] || array_is_list($set)) {
            throw new MaintenanceException("Änderung {$number}: \"set\" braucht Felder, oder \"delete\": true.");
        }
        $after = [...($before ?? array_fill_keys(MaintenanceWriteRepository::READING_FIELDS, null))];
        foreach ($set as $field => $value) {
            $after[$field] = self::fieldValue($dateText, (string) $field, $value);
        }
        self::assertValid($dateText, $after);
        if ($after === $before) {
            throw new MaintenanceException("{$dateText}: Die Änderung ändert nichts.");
        }

        return self::readingResult($dateText, $existing === null ? 'create' : 'update', $existing, $before, $after);
    }

    private function readingDate(string $text): ReadingDate
    {
        try {
            $date = ReadingDate::fromDate($text);
        } catch (InvalidArgumentException) {
            throw new MaintenanceException("{$text}: kein Stichtag.");
        }
        $today = $this->clock->now()->setTimezone(new DateTimeZone(Bootstrap::TIMEZONE))->format('Y-m-d');
        if ($date->windowStart() > $today) {
            throw new MaintenanceException("{$text}: Das Zeitfenster dieses Stichtags hat noch nicht begonnen.");
        }

        return $date;
    }

    private static function fieldValue(string $date, string $field, mixed $value): mixed
    {
        $valid = match ($field) {
            'current_tenths', 'min_tenths', 'max_tenths' => $value === null || (is_int($value)
                && $value >= PlausibilityCheck::LOWEST_TENTHS && $value <= PlausibilityCheck::HIGHEST_TENTHS),
            'read_on', 'reading_time' => $value === null || is_string($value),
            'note' => $value === null || (is_string($value) && mb_strlen($value) <= self::MAX_NOTE),
            default => throw new MaintenanceException("{$date}: unbekanntes Feld {$field}. Erlaubt: "
                . implode(', ', MaintenanceWriteRepository::READING_FIELDS)),
        };
        if (!$valid) {
            throw new MaintenanceException("{$date}: ungültiger Wert für {$field}.");
        }

        return $field === 'note' && $value === '' ? null : $value;
    }

    /**
     * @param array<string, mixed> $after
     */
    private static function assertValid(string $date, array $after): void
    {
        if (self::values($after)->isEmpty()) {
            throw new MaintenanceException("{$date}: Ohne einen der drei Werte bitte löschen statt ändern.");
        }
        try {
            ReadMoment::of(self::text($after['read_on']), self::text($after['reading_time']));
        } catch (CaptureException) {
            throw new MaintenanceException("{$date}: read_on (JJJJ-MM-TT) und reading_time (HH:MM) "
                . 'gehören zusammen, beide gesetzt oder beide null.');
        }
    }

    /**
     * @return Change
     */
    private function settingChange(string $key, mixed $value): array
    {
        if (!in_array($key, self::SETTINGS, true)) {
            throw new MaintenanceException("Einstellung {$key} ist nicht änderbar. Erlaubt: "
                . implode(', ', self::SETTINGS));
        }
        $after = $value === null ? null : self::settingValue($key, $value);
        $before = $this->settings->get($key);
        if ($before === $after) {
            throw new MaintenanceException("Einstellung {$key}: Die Änderung ändert nichts.");
        }

        return ['kind' => 'setting', 'target' => $key, 'action' => 'set', 'version' => null,
            'before' => $before, 'after' => $after];
    }

    private static function settingValue(string $key, mixed $value): string
    {
        $text = is_string($value) ? trim($value) : '';
        $valid = match ($key) {
            TargetTimeSetting::KEY => self::isTargetTime($text),
            default => filter_var($text, FILTER_VALIDATE_EMAIL) !== false
                && strlen($text) <= ReportRecipientSetting::MAX_LENGTH,
        };
        if (!$valid) {
            throw new MaintenanceException("Einstellung {$key}: ungültiger Wert.");
        }

        return $text;
    }

    private static function isTargetTime(string $text): bool
    {
        try {
            TargetTime::fromString($text);

            return true;
        } catch (InvalidArgumentException) {
            return false;
        }
    }

    /**
     * @param Change $change
     * @return list<array<string, mixed>>
     */
    private function warnings(array $change): array
    {
        if ($change['kind'] !== 'reading' || !is_array($change['after'])) {
            return [];
        }
        $date = ReadingDate::fromDate($change['target']);
        $others = array_diff_key($this->readings->findSlot($date->month, $date->slot), [$date->year => true]);
        $found = PlausibilityCheck::check(self::values($change['after']), KnownRange::from($others));
        $warnings = array_map(
            static fn (Warning $warning): array => ['target' => $change['target'], ...$warning->toArray()],
            $found,
        );
        $readOn = self::text($change['after']['read_on']);
        if ($readOn !== null && ($readOn < $date->windowStart() || $readOn > $date->windowEnd())) {
            $warnings[] = ['target' => $change['target'], 'code' => 'read_on_outside_window', 'field' => 'read_on',
                'limit_tenths' => null];
        }

        return $warnings;
    }

    /**
     * @param array<string, mixed>|null $before
     * @param array<string, mixed>|null $after
     * @return Change
     */
    private static function readingResult(
        string $date,
        string $action,
        ?StoredReading $existing,
        ?array $before,
        ?array $after,
    ): array {
        return ['kind' => 'reading', 'target' => $date, 'action' => $action, 'version' => $existing?->version,
            'before' => $before, 'after' => $after];
    }

    /**
     * @return array<string, mixed>
     */
    public static function fields(StoredReading $reading): array
    {
        return [
            'current_tenths' => $reading->currentTenths,
            'min_tenths' => $reading->minTenths,
            'max_tenths' => $reading->maxTenths,
            'read_on' => $reading->readOn,
            'reading_time' => $reading->readingTime,
            'note' => $reading->note,
        ];
    }

    /**
     * @param array<string, mixed> $fields
     */
    private static function values(array $fields): ReadingValues
    {
        $tenths = static fn (string $key): ?int => is_int($fields[$key] ?? null) ? $fields[$key] : null;

        return new ReadingValues($tenths('current_tenths'), $tenths('min_tenths'), $tenths('max_tenths'));
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }
}
