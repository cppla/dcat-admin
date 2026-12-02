<?php

namespace Dcat\Admin\Grid\Exporters;

use Dcat\Admin\Grid;
use Dcat\Admin\Repositories\EloquentRepository;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\CSV\Writer as CsvWriter;
use OpenSpout\Writer\ODS\Options as OdsOptions;
use OpenSpout\Writer\ODS\Writer as OdsWriter;
use OpenSpout\Writer\WriterInterface;
use OpenSpout\Writer\XLSX\Options as XlsxOptions;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;

class ExcelExporter extends AbstractExporter
{
    /**
     * {@inheritdoc}
     */
    public function export()
    {
        $filename = $this->getFilename().'.'.$this->extension;

        $path = tempnam(sys_get_temp_dir(), 'dcat-export-');
        if ($path === false) {
            throw new \RuntimeException('Unable to create an export file.');
        }

        try {
            $this->writeToFile($path);
            // Finish writing before sending headers, and keep private exports out
            // of shared HTTP caches. BinaryFileResponse streams from disk.
            clearstatcache(true, $path);
            response()->download($path, $filename, [
                'Cache-Control' => 'private, no-store',
                'Content-Type' => match ($this->extension) {
                    'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                    'ods' => 'application/vnd.oasis.opendocument.spreadsheet',
                    'csv' => 'text/csv; charset=UTF-8',
                },
            ])->setPrivate()->deleteFileAfterSend(true)->prepare(request())->send();
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }

        exit;
    }

    protected function writeToFile(string $path): void
    {
        // XLSX/ODS writers also create plaintext XML files. Own their parent
        // directory so initialization or ZIP failures cannot leave card data
        // behind when the writer's normal cleanup does not run.
        $workDirectory = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.'dcat-export-work-'.bin2hex(random_bytes(16));
        if (! mkdir($workDirectory, 0700)) {
            throw new \RuntimeException('Unable to create an export working directory.');
        }

        try {
            $writer = $this->makeWriter($workDirectory);
            try {
                $titles = $this->titles === false ? false : $this->titles();
                // Reuse styles: OpenSpout registers styles by object identity.
                // A style per cell would grow memory with multiline exports.
                $textStyle = new Style(shouldWrapText: true);
                $headingStyle = new Style(fontBold: true, shouldWrapText: true);
                $writer->openToFile($path);
                if ($titles) {
                    $writer->addRow($this->makeRow(array_values($titles), $headingStyle));
                }
                $this->withExportSnapshot(function () use ($writer, $titles, $textStyle) {
                    foreach ($this->dataChunks() as $rows) {
                        foreach ($rows as $row) {
                            $values = $titles ? array_map(fn ($key) => $row[$key] ?? null, array_keys($titles)) : array_values($row);
                            $writer->addRow($this->makeRow($values, $textStyle));
                        }
                    }
                });
            } finally {
                $writer->close();
            }
        } finally {
            $this->removeWorkDirectory($workDirectory);
        }
    }

    private function withExportSnapshot(\Closure $writeRows): void
    {
        $repository = $this->grid?->model()->repository();
        if ($this->scope !== Grid\Exporter::SCOPE_ALL || ! $repository instanceof EloquentRepository) {
            $writeRows();

            return;
        }

        $connection = $repository->model()->getConnection();
        $driver = $connection->getDriverName();
        if ($connection->transactionLevel() > 0 || ! in_array($driver, ['mysql', 'mariadb', 'pgsql', 'sqlite'], true)) {
            // A caller-owned transaction determines its own visibility and lifetime.
            $writeRows();

            return;
        }

        if ($driver === 'mysql' || $driver === 'mariadb') {
            // SET TRANSACTION without SESSION affects only the next transaction.
            $connection->getPdo()->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        }
        $connection->transaction(static function () use ($connection, $driver, $writeRows) {
            if ($driver === 'pgsql') {
                $connection->getPdo()->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            }
            $writeRows();
        });
    }

    protected function makeWriter(string $workDirectory): WriterInterface
    {
        return match ($this->extension) {
            'xlsx' => new XlsxWriter(new XlsxOptions(tempFolder: $workDirectory)),
            'ods' => new OdsWriter(new OdsOptions(tempFolder: $workDirectory)),
            'csv' => new CsvWriter(),
            default => throw new \InvalidArgumentException('Unsupported export format.'),
        };
    }

    private function removeWorkDirectory(string $directory): void
    {
        foreach (new \FilesystemIterator($directory, \FilesystemIterator::SKIP_DOTS) as $file) {
            if ($file->isDir() && ! $file->isLink()) {
                $this->removeWorkDirectory($file->getPathname());
            } else {
                unlink($file->getPathname());
            }
        }
        rmdir($directory);
    }

    protected function dataChunks(): \Generator
    {
        if ($this->scope !== Grid\Exporter::SCOPE_ALL) {
            yield $this->buildData();

            return;
        }
        for ($page = 1; ; $page++) {
            $rows = $this->buildData($page);
            if (! count($rows)) {
                break;
            }
            yield $rows;
        }
    }

    protected function makeRow(array $values, Style $style): Row
    {
        return new Row(array_map(function ($value) use ($style) {
            if (is_string($value)) {
                // Never infer a formula from a product name or card string.
                // CSV has no cell types, so prefix formula-like text there.
                if ($this->extension === 'csv' && preg_match('/^(?:[\t\r\n]|\s*[=+@-])/u', $value)) {
                    $value = "'".$value;
                }

                return new StringCell($value, $style);
            }

            return Cell::fromValue($value, $style);
        }, $values));
    }
}
