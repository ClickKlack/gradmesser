<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Export;

use Gradmesser\Export\ExportFilter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ExportFilterTest extends TestCase
{
    public function testDefaultsToAllYearsAndFields(): void
    {
        $filter = ExportFilter::parse([], 2026);

        self::assertNotNull($filter);
        self::assertSame(1979, $filter->fromYear);
        self::assertSame(2026, $filter->toYear);
        self::assertSame(['current', 'min', 'max'], $filter->fields);
        self::assertSame('1979-01-01', $filter->firstDate());
        self::assertSame('2026-12-31', $filter->lastDate());
        self::assertSame('1979-2026', $filter->yearSpan());
    }

    public function testReadsChosenYearsAndFieldsInFixedOrder(): void
    {
        $filter = ExportFilter::parse(['from' => '2000', 'to' => '2000', 'fields' => 'max,current,max'], 2026);

        self::assertNotNull($filter);
        self::assertSame(['current', 'max'], $filter->fields);
        self::assertSame('2000', $filter->yearSpan());
    }

    public function testAcceptsFirstAndCurrentYear(): void
    {
        self::assertNotNull(ExportFilter::parse(['from' => '1979', 'to' => '2026'], 2026));
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function invalidQueries(): array
    {
        return [
            'vor 1979' => [['from' => '1978']],
            'Zukunft' => [['to' => '2027']],
            'verdreht' => [['from' => '2010', 'to' => '2009']],
            'kein Jahr' => [['from' => '20x0']],
            'Liste' => [['from' => ['2000']]],
            'leere Messgrößen' => [['fields' => '']],
            'unbekannte Messgröße' => [['fields' => 'current,mean']],
            'Messgrößen als Liste' => [['fields' => ['current']]],
        ];
    }

    /**
     * @param array<string, mixed> $query
     */
    #[DataProvider('invalidQueries')]
    public function testRejectsInvalidQuery(array $query): void
    {
        self::assertNull(ExportFilter::parse($query, 2026));
    }
}
