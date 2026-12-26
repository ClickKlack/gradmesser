<?php

declare(strict_types=1);

namespace Gradmesser\Tests\Unit\Import;

use Gradmesser\Import\ImportException;
use Gradmesser\Import\WorkbookLoader;
use Gradmesser\Import\WorkbookParser;
use Gradmesser\Tests\Support\TemporaryDirectory;
use Gradmesser\Tests\Support\WorkbookBuilder;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PHPUnit\Framework\TestCase;

final class WorkbookLoaderTest extends TestCase
{
    private TemporaryDirectory $directory;

    protected function setUp(): void
    {
        $this->directory = new TemporaryDirectory();
    }

    protected function tearDown(): void
    {
        $this->directory->remove();
    }

    public function testLoadsOnlyTheThreeSheetsFromFile(): void
    {
        $builder = (new WorkbookBuilder([2001]))->reading('2001-01-05', 1.5, -2, 3);
        $builder->workbook->createSheet()->setTitle('Tabelle4');
        $path = $this->directory->path . '/liste.xlsx';
        (new Xlsx($builder->workbook))->save($path);

        $workbook = WorkbookLoader::load($path);

        self::assertSame(['Sichtag', 'nT', 'hT'], $workbook->getSheetNames());
        self::assertSame(15, (new WorkbookParser())->parse($workbook)[0]->currentTenths);
    }

    public function testMissingFileIsReported(): void
    {
        $this->expectException(ImportException::class);
        $this->expectExceptionMessage('Die Excel-Datei fehlt');

        WorkbookLoader::load($this->directory->path . '/fehlt.xlsx');
    }

    public function testUnreadableFileIsReported(): void
    {
        $path = $this->directory->write('kaputt.xlsx', 'keine Excel-Datei');

        $this->expectException(ImportException::class);
        $this->expectExceptionMessage('Die Excel-Datei lässt sich nicht lesen');

        WorkbookLoader::load($path);
    }
}
