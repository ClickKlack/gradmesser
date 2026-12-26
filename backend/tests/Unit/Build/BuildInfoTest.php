<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Build;

use Gradmesser\Build\BuildInfo;
use Gradmesser\Tests\Support\TemporaryDirectory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class BuildInfoTest extends TestCase
{
    private const VALID = ['version' => '1.9.0', 'build_date' => '2027-03-14', 'commit' => 'abc1234'];

    public function testRoundTripKeepsAllValues(): void
    {
        self::assertSame(self::VALID, BuildInfo::fromArray(self::VALID)->toArray());
    }

    public function testReadsFile(): void
    {
        $directory = new TemporaryDirectory();
        try {
            $path = $directory->write('build-info.json', (string) json_encode(self::VALID));

            self::assertSame('1.9.0', BuildInfo::fromFile($path)->version);
        } finally {
            $directory->remove();
        }
    }

    public function testMissingFileExplainsHowToCreateIt(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('bin/build-info');

        BuildInfo::fromFile('/nicht/vorhanden/build-info.json');
    }

    public function testInvalidJsonIsRejected(): void
    {
        $directory = new TemporaryDirectory();
        try {
            $path = $directory->write('build-info.json', '"nur Text"');

            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('JSON-Objekt');

            BuildInfo::fromFile($path);
        } finally {
            $directory->remove();
        }
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidData(): iterable
    {
        yield 'Version fehlt' => [['version' => null], 'Version'];
        yield 'Version mit v' => [['version' => 'v1.9.0'], 'Version'];
        yield 'Version zweistellig' => [['version' => '1.9'], 'Version'];
        yield 'Datum fehlt' => [['build_date' => null], 'Baudatum fehlt'];
        yield 'Datum deutsch' => [['build_date' => '14.03.2027'], 'Baudatum ist ungültig'];
        yield '30. Februar' => [['build_date' => '2027-02-30'], 'Baudatum ist ungültig'];
        yield 'Commit fehlt' => [['commit' => null], 'Commit'];
        yield 'Commit zu kurz' => [['commit' => 'abc12'], 'Commit'];
        yield 'Commit Großbuchstaben' => [['commit' => 'ABC1234'], 'Commit'];
    }

    /**
     * @param array<string, mixed> $override
     */
    #[DataProvider('invalidData')]
    public function testInvalidValuesAreRejected(array $override, string $expectedMessage): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage($expectedMessage);

        BuildInfo::fromArray(array_merge(self::VALID, $override));
    }

    public function testLeapDayIsAccepted(): void
    {
        $info = BuildInfo::fromArray(array_merge(self::VALID, ['build_date' => '2028-02-29']));

        self::assertSame('2028-02-29', $info->toArray()['build_date']);
    }
}
