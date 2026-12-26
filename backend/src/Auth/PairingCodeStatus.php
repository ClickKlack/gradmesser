<?php

declare(strict_types=1);

namespace Gradmesser\Auth;

/**
 * Stand des neuesten Codes eines Benutzers. Das erzeugende Gerät fragt ihn ab,
 * um zu zeigen, dass das neue Gerät angemeldet ist.
 */
final readonly class PairingCodeStatus
{
    public const NONE = 'none';
    public const PENDING = 'pending';
    public const USED = 'used';
    public const EXPIRED = 'expired';
    public const CANCELLED = 'cancelled';

    public function __construct(
        public string $state,
        public ?int $codeId = null,
        public ?string $deviceLabel = null,
    ) {
    }

    /**
     * @return array{state: string, id: ?int, device_label: ?string}
     */
    public function toArray(): array
    {
        return ['state' => $this->state, 'id' => $this->codeId, 'device_label' => $this->deviceLabel];
    }
}
