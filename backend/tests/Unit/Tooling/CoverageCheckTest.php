<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Tooling;

use Gradmesser\Tooling\CoverageCheck;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class CoverageCheckTest extends TestCase
{
    private CoverageCheck $check;

    protected function setUp(): void
    {
        $this->check = new CoverageCheck('/project', 90.0, ['backend/src/Import', 'backend/src/Statistics/']);
    }

    public function testEnoughCoveragePasses(): void
    {
        $xml = self::clover([
            '/project/backend/src/Http/A.php' => [100, 90],
            '/project/backend/src/Import/B.php' => [10, 10],
        ]);

        self::assertSame([], $this->check->check($xml));
    }

    public function testOverallBelowMinimumFails(): void
    {
        $xml = self::clover(['/project/backend/src/Http/A.php' => [100, 89]]);

        self::assertSame(['Gesamtabdeckung 89.0 % liegt unter 90.0 %'], $this->check->check($xml));
    }

    public function testStrictFileBelowHundredFailsEvenWithGoodOverall(): void
    {
        $xml = self::clover([
            '/project/backend/src/Http/A.php' => [1000, 1000],
            '/project/backend/src/Statistics/Mean.php' => [20, 19],
        ]);

        self::assertSame(['backend/src/Statistics/Mean.php: 95.0 % statt 100 %'], $this->check->check($xml));
    }

    public function testStrictPathMatchesWholeFolderNameOnly(): void
    {
        $xml = self::clover([
            '/project/backend/src/Http/A.php' => [100, 100],
            '/project/backend/src/ImportLegacy/A.php' => [10, 9],
        ]);

        self::assertSame([], $this->check->check($xml));
    }

    public function testBothViolationsAreListedOverallFirst(): void
    {
        $xml = self::clover(['/project/backend/src/Import/B.php' => [10, 5]]);

        self::assertSame([
            'Gesamtabdeckung 50.0 % liegt unter 90.0 %',
            'backend/src/Import/B.php: 50.0 % statt 100 %',
        ], $this->check->check($xml));
    }

    public function testEmptyReportCountsAsFullyCovered(): void
    {
        self::assertSame([], $this->check->check(self::clover([])));
    }

    public function testPathsOutsideProjectStayAbsolute(): void
    {
        $xml = self::clover(['/elsewhere/backend/src/Import/B.php' => [10, 5]]);

        self::assertSame(['Gesamtabdeckung 50.0 % liegt unter 90.0 %'], $this->check->check($xml));
    }

    public function testInvalidXmlIsRejected(): void
    {
        $this->expectException(RuntimeException::class);

        $this->check->check('<kaputt');
    }

    /**
     * @param array<string, array{int, int}> $files
     */
    private static function clover(array $files): string
    {
        $xml = '<?xml version="1.0"?><coverage><project>';
        foreach ($files as $name => [$statements, $covered]) {
            $xml .= sprintf(
                '<file name="%s"><metrics statements="%d" coveredstatements="%d"/></file>',
                $name,
                $statements,
                $covered
            );
        }

        return $xml . '</project></coverage>';
    }
}
