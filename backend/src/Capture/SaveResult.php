<?php

declare(strict_types=1);

namespace Gradmesser\Capture;

/**
 * Antwort auf einen Speichervorgang, so wie sie bei Wiederholung erneut gilt.
 */
final readonly class SaveResult
{
    public const CREATED = 201;
    public const UPDATED = 200;
    public const CONFLICT = 409;

    /**
     * @param array<string, mixed> $body
     */
    public function __construct(public int $status, public array $body)
    {
    }

    /**
     * @return array{status: int, body: array<string, mixed>}
     */
    public function toArray(): array
    {
        return ['status' => $this->status, 'body' => $this->body];
    }

    /**
     * @param array<mixed> $stored
     */
    public static function fromArray(array $stored): self
    {
        $status = $stored['status'] ?? null;
        $body = $stored['body'] ?? null;
        if (!is_int($status) || !is_array($body)) {
            throw new \UnexpectedValueException('Gespeichertes Ergebnis ist unvollständig.');
        }

        /** @var array<string, mixed> $body */
        return new self($status, $body);
    }
}
