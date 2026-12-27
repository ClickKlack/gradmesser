<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Tooling;

use Gradmesser\Tests\Support\TemporaryDirectory;
use Gradmesser\Tooling\Denylist;
use Gradmesser\Tooling\DenylistFinding;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class DenylistTest extends TestCase
{
    private Denylist $denylist;

    protected function setUp(): void
    {
        $this->denylist = new Denylist(['Mustermann', 'example-host.test', 'Jürgen']);
    }

    public function testFindsTermInLineIgnoringCase(): void
    {
        $findings = $this->denylist->scanFile('README.md', "Zeile eins\nGrüße von MUSTERMANN\n");

        self::assertSame(['README.md:2 enthält „Mustermann“'], self::describe($findings));
    }

    public function testFindsUmlautTermsIgnoringCase(): void
    {
        self::assertCount(1, $this->denylist->scanFile('a.txt', 'JÜRGEN'));
    }

    public function testFindsTermInPath(): void
    {
        $findings = $this->denylist->scanFile('docs/mustermann.md', 'harmlos');

        self::assertSame(['docs/mustermann.md enthält „Mustermann“'], self::describe($findings));
    }

    public function testFindsSeveralTermsInOneLine(): void
    {
        self::assertCount(2, $this->denylist->scanFile('a.txt', 'Mustermann auf example-host.test'));
    }

    public function testCleanFileHasNoFindings(): void
    {
        self::assertSame([], $this->denylist->scanFile('a.txt', "recorder\nadmin\nuser@example.org"));
    }

    public function testCopyrightLineInLicenseIsTheOnlyExemption(): void
    {
        $license = "MIT License\n\nCopyright (c) 2026 Max Mustermann\n\nMustermann erlaubt alles.\n";

        $findings = $this->denylist->scanFile('LICENSE', $license);

        self::assertSame(['LICENSE:5 enthält „Mustermann“'], self::describe($findings));
    }

    public function testDedicationSentenceIsExemptInAnyFile(): void
    {
        self::assertSame([], $this->denylist->scanFile('de.ts', "  aboutMadeWith: 'Made with ❤️ für Jürgen.',"));
        $spec = '3. Genau dieser Satz: **„Made with ❤️ für Mustermann.“**';
        self::assertSame([], $this->denylist->scanFile('SPEC.md', $spec));
    }

    public function testNameOutsideTheDedicationIsStillFound(): void
    {
        $findings = $this->denylist->scanFile('a.md', 'Made with ❤️ für Jürgen. Grüße, Jürgen');

        self::assertSame(['a.md:1 enthält „Jürgen“'], self::describe($findings));
        self::assertCount(1, $this->denylist->scanFile('b.md', 'Made with love für Jürgen.'));
        // Zwei Wörter sind keine Widmung mehr: beide Namen bleiben Befunde.
        self::assertSame(
            ['c.md:1 enthält „Mustermann“', 'c.md:1 enthält „Jürgen“'],
            self::describe($this->denylist->scanFile('c.md', 'Made with ❤️ für Jürgen Mustermann.')),
        );
    }

    public function testDedicationIsNotExemptInPathOrCommitText(): void
    {
        self::assertCount(1, $this->denylist->scanText('Made with ❤️ für Jürgen.', 'Commit-Text', 1));
    }

    public function testCopyrightLineIsNotExemptInOtherFiles(): void
    {
        self::assertCount(1, $this->denylist->scanFile('README.md', 'Copyright (c) 2026 Max Mustermann'));
    }

    public function testBinaryContentIsSearchedAsWhole(): void
    {
        $binary = "\x89PNG\r\n\x1a\n\xff\xfeAuthor: mustermann\x00\xff";

        $findings = $this->denylist->scanFile('icon.png', $binary);

        self::assertSame(['icon.png enthält „Mustermann“'], self::describe($findings));
    }

    public function testCleanBinaryHasNoFindings(): void
    {
        self::assertSame([], $this->denylist->scanFile('icon.png', "\x89PNG\xff\xfe\x00"));
    }

    public function testEmptyListIsRejected(): void
    {
        $this->expectException(RuntimeException::class);

        new Denylist([]);
    }

    public function testLoadsFileIgnoringBlankLinesAndComments(): void
    {
        $directory = new TemporaryDirectory();
        try {
            $path = $directory->write('denylist.txt', "# Kommentar\n\n  Mustermann  \n");

            $findings = Denylist::fromFile($path)->scanText('# Kommentar', 'x', 1);
            self::assertSame([], $findings);
            self::assertCount(1, Denylist::fromFile($path)->scanText('mustermann', 'x', 1));
        } finally {
            $directory->remove();
        }
    }

    public function testMissingFileGivesHint(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('local/denylist.txt fehlt');

        Denylist::fromFile('/nicht/vorhanden/denylist.txt');
    }

    public function testFileWithoutTermsIsRejected(): void
    {
        $directory = new TemporaryDirectory();
        try {
            $path = $directory->write('denylist.txt', "# nur Kommentar\n\n");

            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('ist leer');

            Denylist::fromFile($path);
        } finally {
            $directory->remove();
        }
    }

    /**
     * @param list<DenylistFinding> $findings
     * @return list<string>
     */
    private static function describe(array $findings): array
    {
        return array_map(static fn (DenylistFinding $finding): string => $finding->describe(), $findings);
    }
}
