<?php

declare(strict_types=1);

namespace Gradmesser\Auth;

final readonly class User
{
    public function __construct(
        public int $id,
        public string $displayName,
        public Role $role,
        public ?string $passwordHash,
    ) {
    }
}
