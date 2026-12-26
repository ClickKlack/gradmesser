<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit;

use Gradmesser\Tests\Support\TemporaryDirectory;
use Gradmesser\Translator;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class TranslatorTest extends TestCase
{
    public function testReturnsText(): void
    {
        self::assertSame('Hallo', (new Translator(['greeting' => 'Hallo']))->text('greeting'));
    }

    public function testUnknownKeyIsAnError(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('missing');

        (new Translator([]))->text('missing');
    }

    public function testRealLanguageFileContainsStartupMessage(): void
    {
        $translator = Translator::fromFile(dirname(__DIR__, 2) . '/resources/lang/de.php');

        self::assertStringContainsString('nicht erreichbar', $translator->text('startup_failed'));
    }

    public function testFileMustReturnArray(): void
    {
        $this->expectLanguageFileError("<?php return 'Text';", 'Array');
    }

    public function testFileMustContainOnlyTexts(): void
    {
        $this->expectLanguageFileError("<?php return ['key' => 42];", 'nur Texte');
    }

    public function testKeysMustBeStrings(): void
    {
        $this->expectLanguageFileError("<?php return ['Text ohne Schlüssel'];", 'nur Texte');
    }

    private function expectLanguageFileError(string $content, string $message): void
    {
        $directory = new TemporaryDirectory();
        try {
            $path = $directory->write('de.php', $content);
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage($message);

            Translator::fromFile($path);
        } finally {
            $directory->remove();
        }
    }
}
