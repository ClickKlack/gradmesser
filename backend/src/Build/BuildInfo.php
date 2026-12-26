<?php

declare(strict_types=1);

namespace Gradmesser\Build;

use DateTimeImmutable;
use RuntimeException;

/**
 * Version, Baudatum und Commit-Kürzel des laufenden Stands.
 *
 * Die Werte entstehen beim Bauen in build-info.json, damit Oberfläche,
 * Schnittstelle, Mail und Logs garantiert dieselbe Version zeigen.
 */
final class BuildInfo
{
    private function __construct(
        public readonly string $version,
        public readonly DateTimeImmutable $buildDate,
        public readonly string $commit,
    ) {
    }

    public static function fromFile(string $path): self
    {
        if (!is_file($path)) {
            throw new RuntimeException('build-info.json fehlt. Bitte zuerst bin/build-info ausführen.');
        }

        $data = json_decode((string) file_get_contents($path), true);
        if (!is_array($data)) {
            throw new RuntimeException('build-info.json ist kein gültiges JSON-Objekt.');
        }

        return self::fromArray($data);
    }

    /**
     * @param array<mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $version = $data['version'] ?? null;
        $date = $data['build_date'] ?? null;
        $commit = $data['commit'] ?? null;

        if (!is_string($version) || preg_match('/^\d+\.\d+\.\d+$/', $version) !== 1) {
            throw new RuntimeException('build-info.json: Version fehlt oder ist ungültig.');
        }
        if (!is_string($date)) {
            throw new RuntimeException('build-info.json: Baudatum fehlt.');
        }
        $buildDate = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if ($buildDate === false || $buildDate->format('Y-m-d') !== $date) {
            throw new RuntimeException('build-info.json: Baudatum ist ungültig.');
        }
        if (!is_string($commit) || preg_match('/^[0-9a-f]{7,40}$/', $commit) !== 1) {
            throw new RuntimeException('build-info.json: Commit-Kürzel fehlt oder ist ungültig.');
        }

        return new self($version, $buildDate, $commit);
    }

    /**
     * @return array{version: string, build_date: string, commit: string}
     */
    public function toArray(): array
    {
        return [
            'version' => $this->version,
            'build_date' => $this->buildDate->format('Y-m-d'),
            'commit' => $this->commit,
        ];
    }
}
