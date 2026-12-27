<?php

declare(strict_types=1);

namespace Gradmesser\Tooling;

use InvalidArgumentException;

/**
 * Versionsnummer im Format Major.Minor.Patch nach CLAUDE.md, Kapitel 6.
 */
final class SemanticVersion
{
    private function __construct(
        public readonly int $major,
        public readonly int $minor,
        public readonly int $patch,
    ) {
    }

    public static function parse(string $value): self
    {
        if (preg_match('/^(0|[1-9]\d*)\.(0|[1-9]\d*)\.(0|[1-9]\d*)$/', trim($value), $matches) !== 1) {
            throw new InvalidArgumentException('Ungültige Versionsnummer: ' . trim($value));
        }

        return new self((int) $matches[1], (int) $matches[2], (int) $matches[3]);
    }

    public static function initial(): self
    {
        return new self(0, 0, 0);
    }

    /**
     * Prüft, ob diese Version genau eine Erhöhung der vorigen ist.
     *
     * Erlaubt sind nur die drei Folgeversionen, damit keine Nummer übersprungen
     * oder doppelt vergeben wird.
     */
    public function isIncrementOf(self $previous): bool
    {
        $allowed = [
            new self($previous->major + 1, 0, 0),
            new self($previous->major, $previous->minor + 1, 0),
            new self($previous->major, $previous->minor, $previous->patch + 1),
        ];
        foreach ($allowed as $candidate) {
            if ($this->equals($candidate)) {
                return true;
            }
        }

        return false;
    }

    public function isNewerThan(self $other): bool
    {
        return [$this->major, $this->minor, $this->patch] > [$other->major, $other->minor, $other->patch];
    }

    public function equals(self $other): bool
    {
        return $this->major === $other->major
            && $this->minor === $other->minor
            && $this->patch === $other->patch;
    }

    public function __toString(): string
    {
        return $this->major . '.' . $this->minor . '.' . $this->patch;
    }
}
