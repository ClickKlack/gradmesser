<?php

declare(strict_types=1);

namespace Gradmesser;

use RuntimeException;

/**
 * Deutsche Texte für Mails, Exporte und Fehlerseiten aus der Sprachdatei.
 *
 * Ein fehlender Schlüssel ist ein Programmierfehler und fällt deshalb sofort
 * auf, statt den Schlüssel selbst anzuzeigen.
 */
final class Translator
{
    /**
     * @param array<string, string> $texts
     */
    public function __construct(private readonly array $texts)
    {
    }

    public static function fromFile(string $path): self
    {
        $texts = require $path;
        if (!is_array($texts)) {
            throw new RuntimeException('Die Sprachdatei muss ein Array zurückgeben.');
        }
        foreach ($texts as $key => $text) {
            if (!is_string($key) || !is_string($text)) {
                throw new RuntimeException('Die Sprachdatei darf nur Texte enthalten.');
            }
        }

        /** @var array<string, string> $texts */
        return new self($texts);
    }

    public function text(string $key): string
    {
        if (!array_key_exists($key, $this->texts)) {
            throw new RuntimeException('Unbekannter Textschlüssel: ' . $key);
        }

        return $this->texts[$key];
    }

    /**
     * Text mit Platzhaltern wie {name}. Unbekannte Platzhalter bleiben stehen,
     * damit ein Tippfehler in der Sprachdatei auffällt.
     *
     * @param array<string, string> $values
     */
    public function format(string $key, array $values): string
    {
        return (string) preg_replace_callback(
            '/\{(\w+)\}/',
            static fn (array $match): string => $values[$match[1]] ?? $match[0],
            $this->text($key),
        );
    }
}
