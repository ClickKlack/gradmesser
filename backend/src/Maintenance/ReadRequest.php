<?php

declare(strict_types=1);

namespace Gradmesser\Maintenance;

use DateTimeImmutable;

/**
 * Was bin/prod-read lesen will (SPEC 13.8): Bereich, Zeitraum und Anzahl.
 */
final class ReadRequest
{
    public const RESOURCES = [
        'status', 'readings', 'history', 'tasks', 'deliveries', 'reminders', 'settings', 'logs', 'backups',
    ];
    public const DEFAULT_LIMIT = 100;
    public const MAX_LIMIT = 1000;

    private function __construct(
        public readonly string $resource,
        public readonly ?string $from,
        public readonly ?string $to,
        public readonly int $limit,
    ) {
    }

    /**
     * @param list<string> $arguments Bereich, dann --from=, --to=, --limit=
     */
    public static function fromArguments(array $arguments): self
    {
        $resource = array_shift($arguments);
        if ($resource === null || !in_array($resource, self::RESOURCES, true)) {
            throw new MaintenanceException(
                'Bereich fehlt oder ist unbekannt. Erlaubt: ' . implode(', ', self::RESOURCES)
            );
        }
        $options = [];
        foreach ($arguments as $argument) {
            if (preg_match('/^--(from|to|limit)=(.+)$/', $argument, $match) !== 1 || isset($options[$match[1]])) {
                throw new MaintenanceException('Unbekannte oder doppelte Angabe: ' . $argument);
            }
            $options[$match[1]] = $match[2];
        }
        $from = self::date($options['from'] ?? null, '--from');
        $to = self::date($options['to'] ?? null, '--to');
        if ($from !== null && $to !== null && $from > $to) {
            throw new MaintenanceException('--from liegt nach --to.');
        }

        return new self($resource, $from, $to, self::limit($options['limit'] ?? null));
    }

    private static function date(?string $value, string $name): ?string
    {
        if ($value === null) {
            return null;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw new MaintenanceException($name . ' braucht ein Datum wie 2026-12-28.');
        }

        return $value;
    }

    private static function limit(?string $value): int
    {
        if ($value === null) {
            return self::DEFAULT_LIMIT;
        }
        if (preg_match('/^[1-9]\d*$/', $value) !== 1 || (int) $value > self::MAX_LIMIT) {
            throw new MaintenanceException('--limit braucht eine Zahl von 1 bis ' . self::MAX_LIMIT . '.');
        }

        return (int) $value;
    }
}
