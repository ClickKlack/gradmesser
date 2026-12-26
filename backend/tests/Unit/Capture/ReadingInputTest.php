<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Capture;

use Gradmesser\Capture\CaptureException;
use Gradmesser\Capture\ReadingInput;
use Gradmesser\Capture\SaveResult;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

final class ReadingInputTest extends TestCase
{
    private const UUID = '0b6c2f4e-1a2b-4c3d-8e9f-0a1b2c3d4e5f';

    /**
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private static function body(array $overrides = []): array
    {
        return [
            'client_uuid' => self::UUID,
            'version' => null,
            'read_on' => '2026-12-26',
            'reading_time' => '16:42',
            'current_tenths' => -37,
            'min_tenths' => -52,
            'max_tenths' => 0,
            ...$overrides,
        ];
    }

    public function testReadsCompleteInput(): void
    {
        $input = ReadingInput::fromArray(self::body(['version' => 3, 'confirmed' => true]));

        self::assertSame(self::UUID, $input->clientUuid);
        self::assertSame(3, $input->version);
        self::assertSame(['2026-12-26', '16:42'], [$input->readAt->date, $input->readAt->time]);
        self::assertTrue($input->readAt->isKnown());
        self::assertSame([-37, -52, 0], [$input->values->currentTenths, $input->values->minTenths,
            $input->values->maxTenths]);
        self::assertTrue($input->confirmed);
    }

    public function testUnknownTimeAndGapsAreAllowed(): void
    {
        $input = ReadingInput::fromArray(self::body(['read_on' => null, 'reading_time' => null,
            'min_tenths' => null, 'max_tenths' => null]));

        self::assertNull($input->readAt->time);
        self::assertFalse($input->readAt->isKnown());
        self::assertNull($input->values->minTenths);
        self::assertFalse($input->confirmed);
        self::assertFalse($input->values->isEmpty());
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function invalidBodies(): iterable
    {
        yield 'ohne UUID' => [['client_uuid' => null], 'invalid_request'];
        yield 'UUID in Großbuchstaben' => [['client_uuid' => strtoupper(self::UUID)], 'invalid_request'];
        yield 'Version 0' => [['version' => 0], 'invalid_request'];
        yield 'Version als Text' => [['version' => '1'], 'invalid_request'];
        yield 'confirmed als Text' => [['confirmed' => 'ja'], 'invalid_request'];
        yield 'Kommazahl statt Zehntel' => [['current_tenths' => 3.7], 'invalid_request'];
        yield 'Zahl als Text' => [['max_tenths' => '12'], 'invalid_request'];
        yield 'alle Werte fehlen' => [['current_tenths' => null, 'min_tenths' => null, 'max_tenths' => null],
            'values_missing'];
        yield 'zu kalt' => [['min_tenths' => -401], 'value_out_of_range'];
        yield 'zu warm' => [['max_tenths' => 601], 'value_out_of_range'];
        yield 'Uhrzeit ohne Null' => [['reading_time' => '9:05'], 'invalid_time'];
        yield 'Uhrzeit 24:00' => [['reading_time' => '24:00'], 'invalid_time'];
        yield 'Uhrzeit als Zahl' => [['reading_time' => 1642], 'invalid_time'];
        yield 'Datum ohne Uhrzeit' => [['reading_time' => null], 'invalid_time'];
        yield 'Uhrzeit ohne Datum' => [['read_on' => null], 'invalid_time'];
        yield 'Datum im falschen Format' => [['read_on' => '26.12.2026'], 'invalid_time'];
        yield 'kein Kalendertag' => [['read_on' => '2026-02-30'], 'invalid_time'];
        yield 'Datum als Zahl' => [['read_on' => 20261226], 'invalid_time'];
    }

    /**
     * @param array<string, mixed> $overrides
     */
    #[DataProvider('invalidBodies')]
    public function testRejectsInvalidInput(array $overrides, string $code): void
    {
        try {
            ReadingInput::fromArray(self::body($overrides));
            self::fail('Keine Ausnahme');
        } catch (CaptureException $exception) {
            self::assertSame($code, $exception->errorCode);
        }
    }

    public function testStoredResultMustBeComplete(): void
    {
        self::assertSame(409, SaveResult::fromArray(['status' => 409, 'body' => []])->status);

        $this->expectException(UnexpectedValueException::class);
        SaveResult::fromArray(['status' => '200']);
    }
}
