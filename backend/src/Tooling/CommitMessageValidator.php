<?php

declare(strict_types=1);

namespace Gradmesser\Tooling;

use InvalidArgumentException;

/**
 * Prüft den Commit-Text nach CLAUDE.md, Kapitel 6.
 *
 * Verlangt werden die erhöhte Version am Anfang, ein Eintrag im CHANGELOG und
 * die Zeilen zu Tests und Smoke-Test. So steht im Git, dass beides vorlag.
 */
final class CommitMessageValidator
{
    private const SMOKE_TEST_RESULTS = ['bestanden', 'angesehen'];

    public function __construct(private readonly Denylist $denylist)
    {
    }

    /**
     * @param list<string> $existingTags
     * @return list<string> Fehlermeldungen, leer bei gültigem Text
     */
    public function validate(
        string $message,
        string $stagedVersion,
        string $previousVersion,
        string $changelog,
        array $existingTags,
    ): array {
        $lines = self::meaningfulLines($message);
        if ($lines === []) {
            return ['Der Commit-Text ist leer.'];
        }

        $errors = $this->validateVersion($lines[0], $stagedVersion, $previousVersion, $changelog, $existingTags);
        $errors = [...$errors, ...self::validateResultLines($lines)];
        foreach ($this->denylist->scanText(implode("\n", $lines), 'Commit-Text', 0) as $finding) {
            $errors[] = $finding->describe();
        }

        return $errors;
    }

    /**
     * @param list<string> $existingTags
     * @return list<string>
     */
    private function validateVersion(
        string $subject,
        string $stagedVersion,
        string $previousVersion,
        string $changelog,
        array $existingTags,
    ): array {
        try {
            $current = SemanticVersion::parse($stagedVersion);
            $previous = SemanticVersion::parse($previousVersion);
        } catch (InvalidArgumentException $exception) {
            return [$exception->getMessage()];
        }

        $errors = [];
        if (!$current->isIncrementOf($previous)) {
            $errors[] = sprintf('VERSION muss genau eine Erhöhung von %s sein, ist aber %s.', $previous, $current);
        }
        if (in_array('v' . $current, $existingTags, true)) {
            $errors[] = sprintf('Die Version %s ist schon vergeben (Tag v%s).', $current, $current);
        }
        if (preg_match('/^' . preg_quote($current . ': ', '/') . '\S/u', $subject) !== 1) {
            $errors[] = sprintf('Die erste Zeile muss mit „%s: “ und einem Text beginnen.', $current);
        }
        if (preg_match('/^## ' . preg_quote((string) $current, '/') . '(\s|$)/m', $changelog) !== 1) {
            $errors[] = sprintf('CHANGELOG.md enthält keinen Abschnitt „## %s“.', $current);
        }

        return $errors;
    }

    /**
     * @param list<string> $lines
     * @return list<string>
     */
    private static function validateResultLines(array $lines): array
    {
        $errors = [];
        if (!in_array('Tests: grün', $lines, true)) {
            $errors[] = 'Die Zeile „Tests: grün“ fehlt.';
        }
        $smokeTestLines = array_map(
            static fn (string $result): string => 'Smoke-Test: ' . $result,
            self::SMOKE_TEST_RESULTS
        );
        if (array_intersect($smokeTestLines, $lines) === []) {
            $errors[] = 'Die Zeile „Smoke-Test: bestanden“ (oder „angesehen“ bei reinen Textänderungen) fehlt.';
        }

        return $errors;
    }

    /**
     * Zeilen ohne Git-Kommentare und ohne Leerraum am Rand.
     *
     * @return list<string>
     */
    private static function meaningfulLines(string $message): array
    {
        $lines = [];
        foreach (preg_split('/\R/u', $message) ?: [] as $line) {
            if (str_starts_with($line, '#')) {
                continue;
            }
            $lines[] = trim($line);
        }
        while ($lines !== [] && $lines[0] === '') {
            array_shift($lines);
        }

        return $lines;
    }
}
