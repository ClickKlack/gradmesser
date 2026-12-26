<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Auth;

use Gradmesser\Auth\AuthException;
use Gradmesser\Auth\DeviceLabel;
use Gradmesser\Auth\DeviceToken;
use Gradmesser\Tests\Support\SequenceRandomSource;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DeviceLabelTest extends TestCase
{
    public function testWhitespaceIsNormalized(): void
    {
        self::assertSame('Handy von Mama', DeviceLabel::normalize("  Handy \t von\n Mama "));
    }

    public function testFortyCharactersWithUmlautsAreAllowed(): void
    {
        $label = str_repeat('ä', 40);

        self::assertSame($label, DeviceLabel::normalize($label));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function invalidLabels(): iterable
    {
        yield 'leer' => [''];
        yield 'nur Leerzeichen' => ['   '];
        yield 'zu lang' => [str_repeat('ä', 41)];
        yield 'Zahl' => [7];
        yield 'fehlt' => [null];
        yield 'kein UTF-8' => ["\xff"];
    }

    #[DataProvider('invalidLabels')]
    public function testInvalidLabelIsRejected(mixed $label): void
    {
        $this->expectException(AuthException::class);
        $this->expectExceptionMessage(AuthException::LABEL_INVALID);

        DeviceLabel::normalize($label);
    }

    public function testTokenIsLongRandomHex(): void
    {
        $random = new SequenceRandomSource();

        $first = DeviceToken::generate($random);
        $second = DeviceToken::generate($random);

        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $first);
        self::assertNotSame($first, $second);
        self::assertSame(hash('sha256', $first), DeviceToken::hash($first));
    }
}
