<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Tooling;

use Gradmesser\Tooling\CommitMessageValidator;
use Gradmesser\Tooling\Denylist;
use PHPUnit\Framework\TestCase;

final class CommitMessageValidatorTest extends TestCase
{
    private const VALID_MESSAGE = <<<'TEXT'
        1.9.0: Zahlentabelle für Monate ergänzt

        Zeigt Monatswerte aller Jahre nebeneinander, weil die Übersicht
        in Excel so gewohnt ist.

        Tests: grün
        Smoke-Test: bestanden
        TEXT;

    private const CHANGELOG = "# Änderungen\n\n## 1.9.0 – 2027-03-14\n\n- Neu\n\n## 1.8.3 – 2027-03-01\n";

    private CommitMessageValidator $validator;

    protected function setUp(): void
    {
        $this->validator = new CommitMessageValidator(new Denylist(['Mustermann']));
    }

    public function testValidMessagePasses(): void
    {
        self::assertSame([], $this->validate(self::VALID_MESSAGE));
    }

    public function testGitCommentsAndLeadingBlankLinesAreIgnored(): void
    {
        $message = "\n\n" . self::VALID_MESSAGE . "\n# Bitte Commit-Text eingeben\n# Mustermann\n";

        self::assertSame([], $this->validate($message));
    }

    public function testTextOnlyChangeMayBeViewedInsteadOfTested(): void
    {
        $message = str_replace('Smoke-Test: bestanden', 'Smoke-Test: angesehen', self::VALID_MESSAGE);

        self::assertSame([], $this->validate($message));
    }

    public function testEmptyMessage(): void
    {
        self::assertSame(['Der Commit-Text ist leer.'], $this->validate("# nur Kommentar\n"));
    }

    public function testSubjectMustStartWithVersion(): void
    {
        $message = str_replace('1.9.0: ', '', self::VALID_MESSAGE);

        self::assertSame(['Die erste Zeile muss mit „1.9.0: “ und einem Text beginnen.'], $this->validate($message));
    }

    public function testSubjectNeedsTextAfterVersion(): void
    {
        $message = "1.9.0: \n\nTests: grün\nSmoke-Test: bestanden";

        self::assertSame(['Die erste Zeile muss mit „1.9.0: “ und einem Text beginnen.'], $this->validate($message));
    }

    public function testVersionMustBeIncremented(): void
    {
        $message = str_replace('1.9.0', '1.8.5', self::VALID_MESSAGE);

        $errors = $this->validate($message, '1.8.5', '1.8.3');

        self::assertContains('VERSION muss genau eine Erhöhung von 1.8.3 sein, ist aber 1.8.5.', $errors);
    }

    public function testIntermediateCommitWithoutVersionPasses(): void
    {
        $message = "Kopplung ergänzt\n\nOhne Passwort.\n\nTests: grün\nSmoke-Test: bestanden";

        // Weder CHANGELOG-Eintrag noch freier Tag nötig: Es entsteht keine neue Version.
        self::assertSame([], $this->validate($message, '1.8.3', '1.8.3', changelog: '', tags: ['v1.8.3']));
    }

    public function testIntermediateCommitMustNotClaimAVersion(): void
    {
        $message = str_replace('1.9.0', '1.8.3', self::VALID_MESSAGE);

        self::assertSame(
            ['VERSION ist unverändert, das ist ein Zwischencommit: Die erste Zeile beginnt dann ohne Versionsnummer.'],
            $this->validate($message, '1.8.3', '1.8.3'),
        );
    }

    public function testIntermediateCommitStillNeedsResultLines(): void
    {
        self::assertSame(
            [
                'Die Zeile „Tests: grün“ fehlt.',
                'Die Zeile „Smoke-Test: bestanden“ (oder „angesehen“ bei reinen Textänderungen) fehlt.',
            ],
            $this->validate("Kopplung ergänzt\n", '1.8.3', '1.8.3'),
        );
    }

    public function testInvalidVersionFileIsReported(): void
    {
        self::assertContains('Ungültige Versionsnummer: kaputt', $this->validate(self::VALID_MESSAGE, 'kaputt'));
    }

    public function testExistingTagBlocksReuse(): void
    {
        $errors = $this->validate(self::VALID_MESSAGE, tags: ['v1.8.3', 'v1.9.0']);

        self::assertSame(['Die Version 1.9.0 ist schon vergeben (Tag v1.9.0).'], $errors);
    }

    public function testChangelogEntryIsRequired(): void
    {
        $errors = $this->validate(self::VALID_MESSAGE, changelog: "## 1.9.01\n## 1.8.3\n");

        self::assertSame(['CHANGELOG.md enthält keinen Abschnitt „## 1.9.0“.'], $errors);
    }

    public function testResultLinesAreRequired(): void
    {
        $message = str_replace(
            ["Tests: grün\n", 'Smoke-Test: bestanden'],
            ['', 'Smoke-Test: offen'],
            self::VALID_MESSAGE
        );

        self::assertSame([
            'Die Zeile „Tests: grün“ fehlt.',
            'Die Zeile „Smoke-Test: bestanden“ (oder „angesehen“ bei reinen Textänderungen) fehlt.',
        ], $this->validate($message));
    }

    public function testDenylistedTermInMessageIsReported(): void
    {
        $message = str_replace('Zeigt', 'Mustermann zeigt', self::VALID_MESSAGE);

        self::assertSame(['Commit-Text enthält „Mustermann“'], $this->validate($message));
    }

    /**
     * @param list<string> $tags
     * @return list<string>
     */
    private function validate(
        string $message,
        string $staged = '1.9.0',
        string $previous = '1.8.3',
        string $changelog = self::CHANGELOG,
        array $tags = ['v1.8.3'],
    ): array {
        return $this->validator->validate($message, $staged, $previous, $changelog, $tags);
    }
}
