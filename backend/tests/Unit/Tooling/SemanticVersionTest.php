<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Tooling;

use Gradmesser\Tooling\SemanticVersion;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SemanticVersionTest extends TestCase
{
    public function testParsesAndPrints(): void
    {
        $version = SemanticVersion::parse(" 1.10.3\n");

        self::assertSame([1, 10, 3], [$version->major, $version->minor, $version->patch]);
        self::assertSame('1.10.3', (string) $version);
    }

    public function testInitialIsZero(): void
    {
        self::assertSame('0.0.0', (string) SemanticVersion::initial());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidVersions(): iterable
    {
        yield 'leer' => [''];
        yield 'mit v' => ['v1.0.0'];
        yield 'zwei Stellen' => ['1.0'];
        yield 'vier Stellen' => ['1.0.0.0'];
        yield 'führende Null' => ['1.01.0'];
        yield 'Vorabversion' => ['1.0.0-beta'];
        yield 'negativ' => ['-1.0.0'];
    }

    #[DataProvider('invalidVersions')]
    public function testRejectsInvalidVersions(string $value): void
    {
        $this->expectException(InvalidArgumentException::class);

        SemanticVersion::parse($value);
    }

    /**
     * @return iterable<string, array{string, string, bool}>
     */
    public static function increments(): iterable
    {
        yield 'Patch' => ['1.8.3', '1.8.4', true];
        yield 'Minor' => ['1.8.3', '1.9.0', true];
        yield 'Major' => ['1.8.3', '2.0.0', true];
        yield 'Start' => ['0.0.0', '0.1.0', true];
        yield 'gleich' => ['1.8.3', '1.8.3', false];
        yield 'übersprungen' => ['1.8.3', '1.8.5', false];
        yield 'Minor ohne Patch-Reset' => ['1.8.3', '1.9.3', false];
        yield 'Major ohne Reset' => ['1.8.3', '2.8.3', false];
        yield 'kleiner' => ['1.8.3', '1.8.2', false];
    }

    #[DataProvider('increments')]
    public function testRecognisesExactlyOneIncrement(string $previous, string $current, bool $expected): void
    {
        self::assertSame(
            $expected,
            SemanticVersion::parse($current)->isIncrementOf(SemanticVersion::parse($previous))
        );
    }

    public function testComparesVersionsNumerically(): void
    {
        self::assertTrue(SemanticVersion::parse('0.10.0')->isNewerThan(SemanticVersion::parse('0.9.9')));
        self::assertTrue(SemanticVersion::parse('1.0.0')->isNewerThan(SemanticVersion::parse('0.99.99')));
        self::assertTrue(SemanticVersion::parse('0.9.1')->isNewerThan(SemanticVersion::parse('0.9.0')));
        self::assertFalse(SemanticVersion::parse('0.9.0')->isNewerThan(SemanticVersion::parse('0.9.0')));
        self::assertFalse(SemanticVersion::parse('0.8.9')->isNewerThan(SemanticVersion::parse('0.9.0')));
    }
}
