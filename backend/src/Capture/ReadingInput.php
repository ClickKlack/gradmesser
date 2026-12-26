<?php

declare(strict_types=1);

namespace Gradmesser\Capture;

use Gradmesser\Plausibility\PlausibilityCheck;

/**
 * Inhalt von PUT /readings/{date}, geprüft auf Form, nicht auf Plausibilität.
 */
final readonly class ReadingInput
{
    private const UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/';

    private function __construct(
        public string $clientUuid,
        public ?int $version,
        public ReadMoment $readAt,
        public ReadingValues $values,
        public bool $confirmed,
    ) {
    }

    /**
     * @param array<mixed> $body
     */
    public static function fromArray(array $body): self
    {
        $uuid = $body['client_uuid'] ?? null;
        $version = $body['version'] ?? null;
        $confirmed = $body['confirmed'] ?? false;
        if (!is_string($uuid) || preg_match(self::UUID, $uuid) !== 1) {
            throw new CaptureException(CaptureException::INVALID_REQUEST);
        }
        if (($version !== null && (!is_int($version) || $version < 1)) || !is_bool($confirmed)) {
            throw new CaptureException(CaptureException::INVALID_REQUEST);
        }
        $values = new ReadingValues(
            self::tenths($body, 'current_tenths'),
            self::tenths($body, 'min_tenths'),
            self::tenths($body, 'max_tenths'),
        );
        if ($values->isEmpty()) {
            throw new CaptureException(CaptureException::VALUES_MISSING);
        }
        if (!PlausibilityCheck::isStorable($values)) {
            throw new CaptureException(CaptureException::VALUE_OUT_OF_RANGE);
        }

        return new self($uuid, $version, self::moment($body), $values, $confirmed);
    }

    /**
     * @param array<mixed> $body
     */
    private static function tenths(array $body, string $key): ?int
    {
        $value = $body[$key] ?? null;
        if ($value !== null && !is_int($value)) {
            // Zehntelgrad sind ganze Zahlen; 3.7 wäre ein Fehler der Oberfläche.
            throw new CaptureException(CaptureException::INVALID_REQUEST);
        }

        return $value;
    }

    /**
     * Echter Zeitpunkt vor Ort, minutengenau, oder beides NULL für „Weiß ich nicht“ (SPEC 5.2).
     *
     * @param array<mixed> $body
     */
    private static function moment(array $body): ReadMoment
    {
        $date = $body['read_on'] ?? null;
        $time = $body['reading_time'] ?? null;
        if (($date !== null && !is_string($date)) || ($time !== null && !is_string($time))) {
            throw new CaptureException(CaptureException::INVALID_TIME);
        }

        return ReadMoment::of($date, $time);
    }
}
