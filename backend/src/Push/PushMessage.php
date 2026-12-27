<?php

declare(strict_types=1);

namespace Gradmesser\Push;

/**
 * Inhalt einer Push-Nachricht. Den Text wählt der Service Worker, damit er
 * auch weiß, ob die Werte schon auf dem Gerät liegen (SPEC 5.7).
 */
final readonly class PushMessage
{
    public const TEST = 'test';
    public const BEFORE = 'before';
    public const AFTER = 'after';

    /**
     * @param int $ttl Lebensdauer in Sekunden; danach stellt der Push-Dienst nicht mehr zu
     * @param int|null $leadMinutes Vorlauf für den Text „In 15 Minuten ist Ablesezeit“
     */
    public function __construct(
        public string $kind,
        public ?string $readingDate,
        public int $ttl,
        public ?int $leadMinutes = null,
    ) {
    }

    public function payload(): string
    {
        return json_encode(
            ['kind' => $this->kind, 'reading_date' => $this->readingDate, 'lead_minutes' => $this->leadMinutes],
            JSON_THROW_ON_ERROR,
        );
    }
}
