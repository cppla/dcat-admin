<?php

namespace Dcat\Admin\Tests\Compatibility;

use Dcat\Admin\Grid\Exporter;
use Dcat\Admin\Grid\Exporters\ExcelExporter;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\ODS\Reader as OdsReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use OpenSpout\Writer\WriterInterface;
use PHPUnit\Framework\TestCase;

class ExporterCompatibilityTest extends TestCase
{
    public function testFormatsPreserveTextAndHeadingOrderAcrossChunks(): void
    {
        $cards = ['=1+1', '+1+1', '-1+1', '@SUM(1,1)', '0012345678901234567890', "中文\nsecond line", 'comma, quote"'];
        foreach (['xlsx', 'ods', 'csv'] as $format) {
            $exporter = $this->exporter($cards)->extension($format);
            $path = tempnam(sys_get_temp_dir(), 'dcat-export-test-');
            try {
                $exporter->writeFixture($path, Exporter::SCOPE_ALL);
                $this->assertDirectoryDoesNotExist($exporter->workDirectory);
                $rows = $this->readRows($path, $format);
                $this->assertSame(['Card', 'Product'], $rows[0]);
                foreach ($cards as $index => $card) {
                    $expected = $format === 'csv' && $index < 4 ? "'".$card : $card;
                    $this->assertSame([$expected, 'Fixture'], $rows[$index + 1]);
                }
                $this->assertCount(count($cards) + 1, $rows);
                $this->assertSame([1, 2, 3, 4, 5], $exporter->pages);
                if ($format !== 'csv') {
                    $zip = new \ZipArchive();
                    $this->assertTrue($zip->open($path));
                    $xml = $zip->getFromName($format === 'xlsx' ? 'xl/worksheets/sheet1.xml' : 'content.xml');
                    $this->assertStringNotContainsString('<f>', $xml);
                    $this->assertStringNotContainsString('table:formula=', $xml);
                    $this->assertStringNotContainsString('DO-NOT-EXPORT', $xml);
                    $zip->close();
                }
            } finally {
                unlink($path);
            }
        }
    }

    public function testCurrentAndSelectedScopesDoNotFetchUnrequestedPagesAndEmptyExportsHaveHeadings(): void
    {
        foreach ([Exporter::SCOPE_CURRENT_PAGE, Exporter::SCOPE_SELECTED_ROWS] as $scope) {
            $exporter = $this->exporter(['first', 'second', 'third']);
            $path = tempnam(sys_get_temp_dir(), 'dcat-export-test-');
            try {
                $exporter->writeFixture($path, $scope);
                $this->assertSame([null], $exporter->pages);
                $this->assertCount(4, $this->readRows($path, 'xlsx'));
            } finally {
                unlink($path);
            }
        }
        $path = tempnam(sys_get_temp_dir(), 'dcat-export-test-');
        try {
            $exporter = $this->exporter([]);
            $exporter->writeFixture($path, Exporter::SCOPE_ALL);
            $this->assertSame([['Card', 'Product']], $this->readRows($path, 'xlsx'));
        } finally {
            unlink($path);
        }
    }

    public function testMultilineRowsReuseStylesInsteadOfGrowingTheStyleTable(): void
    {
        $exporter = $this->exporter(array_fill(0, 10000, "first\nsecond"));
        $path = tempnam(sys_get_temp_dir(), 'dcat-export-test-');
        try {
            $exporter->writeFixture($path, Exporter::SCOPE_ALL);
            $zip = new \ZipArchive();
            $this->assertTrue($zip->open($path));
            $xml = simplexml_load_string($zip->getFromName('xl/styles.xml'));
            $this->assertLessThanOrEqual(3, (int) $xml->cellXfs['count']);
            $this->assertSame(10001, count($this->readRows($path, 'xlsx')));
            $zip->close();
        } finally {
            unlink($path);
        }
    }

    public function testDisabledTitlesPreserveAllValuesInTheirOriginalOrder(): void
    {
        foreach (['xlsx', 'ods', 'csv'] as $format) {
            $exporter = $this->exporter(['001234'])->extension($format)->titles(false);
            $path = tempnam(sys_get_temp_dir(), 'dcat-export-test-');
            try {
                $exporter->writeFixture($path, Exporter::SCOPE_ALL);
                $this->assertSame([['Fixture', 'DO-NOT-EXPORT', '001234']], $this->readRows($path, $format));
                $this->assertDirectoryDoesNotExist($exporter->workDirectory);
            } finally {
                unlink($path);
            }
        }
    }

    public function testRealWritersCleanTemporaryXmlWhenFetchingRowsFails(): void
    {
        foreach (['xlsx', 'ods'] as $format) {
            $exporter = $this->exporter(['card'])->extension($format);
            $exporter->beforeBuild = function () use ($exporter) {
                // A real writer has opened its workbook and written headings.
                $this->assertNotEmpty(glob($exporter->workDirectory.'/*'));
                throw new \RuntimeException('fixture query failed');
            };
            $path = tempnam(sys_get_temp_dir(), 'dcat-export-test-');
            try {
                try {
                    $exporter->writeFixture($path, Exporter::SCOPE_ALL);
                    $this->fail('Expected the row query to fail.');
                } catch (\RuntimeException $exception) {
                    $this->assertSame('fixture query failed', $exception->getMessage());
                }
                $this->assertDirectoryDoesNotExist($exporter->workDirectory);
            } finally {
                unlink($path);
            }
        }
    }

    public function testFactoryOpenAndCloseFailuresCleanPrivateWorkDirectoryWithoutFollowingSymlinks(): void
    {
        foreach (['factory', 'open', 'close'] as $phase) {
            $outside = sys_get_temp_dir().'/dcat-export-outside-'.bin2hex(random_bytes(8));
            mkdir($outside, 0700);
            file_put_contents($outside.'/keep.txt', 'unrelated file');
            $exporter = $this->exporter(['card']);
            $exporter->writerFactory = function (string $workDirectory) use ($phase, $outside): WriterInterface {
                $this->assertSame(0700, fileperms($workDirectory) & 0777);
                mkdir($workDirectory.'/nested');
                file_put_contents($workDirectory.'/nested/card.xml', 'private card data');
                symlink($outside, $workDirectory.'/outside-link');
                if ($phase === 'factory') {
                    throw new \RuntimeException('fixture factory failed');
                }

                $writer = $this->createMock(WriterInterface::class);
                $open = $writer->expects($this->once())->method('openToFile');
                $close = $writer->expects($this->once())->method('close');
                if ($phase === 'open') {
                    $open->willThrowException(new \RuntimeException('fixture open failed'));
                } else {
                    $close->willThrowException(new \RuntimeException('fixture close failed'));
                }

                return $writer;
            };
            $path = tempnam(sys_get_temp_dir(), 'dcat-export-test-');
            try {
                try {
                    $exporter->writeFixture($path, Exporter::SCOPE_ALL);
                    $this->fail('Expected the writer to fail.');
                } catch (\RuntimeException $exception) {
                    $this->assertSame('fixture '.$phase.' failed', $exception->getMessage());
                }
                $this->assertDirectoryDoesNotExist($exporter->workDirectory);
                $this->assertFileExists($outside.'/keep.txt');
                $this->assertSame('unrelated file', file_get_contents($outside.'/keep.txt'));
            } finally {
                unlink($path);
                if (is_file($outside.'/keep.txt')) {
                    unlink($outside.'/keep.txt');
                }
                if (is_dir($outside)) {
                    rmdir($outside);
                }
            }
        }
    }

    private function readRows(string $path, string $format): array
    {
        $reader = match ($format) {
            'xlsx' => new XlsxReader(), 'ods' => new OdsReader(), 'csv' => new CsvReader(),
        };
        $reader->open($path);
        try {
            $rows = [];
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    $rows[] = $row->toArray();
                }
            }

            return $rows;
        } finally {
            $reader->close();
        }
    }

    private function exporter(array $cards): ExcelExporter
    {
        return new class($cards) extends ExcelExporter {
            public array $pages = [];
            public ?string $workDirectory = null;
            public ?\Closure $writerFactory = null;
            public ?\Closure $beforeBuild = null;
            public function __construct(private array $cards)
            {
                parent::__construct(['carmi' => 'Card', 'goods.gd_name' => 'Product']);
            }
            public function writeFixture(string $path, string $scope): void
            {
                $this->scope = $scope;
                $this->writeToFile($path);
            }
            public function buildData(?int $page = null, ?int $perPage = null)
            {
                if ($this->beforeBuild) {
                    ($this->beforeBuild)();
                }
                $this->pages[] = $page;
                $cards = $page ? array_slice($this->cards, ($page - 1) * 2, 2) : $this->cards;

                return array_map(fn ($card) => ['goods.gd_name' => 'Fixture', 'secret' => 'DO-NOT-EXPORT', 'carmi' => $card], $cards);
            }
            protected function makeWriter(string $workDirectory): WriterInterface
            {
                $this->workDirectory = $workDirectory;

                return $this->writerFactory ? ($this->writerFactory)($workDirectory) : parent::makeWriter($workDirectory);
            }
        };
    }
}
