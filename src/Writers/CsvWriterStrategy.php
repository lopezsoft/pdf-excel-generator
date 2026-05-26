<?php

declare(strict_types=1);

namespace Lopezsoft\PdfExcelGenerator\Writers;

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\IWriter;
use PhpOffice\PhpSpreadsheet\Writer\Csv;
use Lopezsoft\PdfExcelGenerator\Contracts\SpreadsheetWriterStrategy;

/**
 * Strategy para archivos CSV.
 */
final class CsvWriterStrategy implements SpreadsheetWriterStrategy
{
    public function createWriter(Spreadsheet $spreadsheet): IWriter
    {
        return new Csv($spreadsheet);
    }

    public function applyOptions(IWriter $writer, array $options = []): void
    {
        if (!$writer instanceof Csv) {
            return;
        }

        if (isset($options['delimiter'])) {
            $writer->setDelimiter((string) $options['delimiter']);
        }

        if (isset($options['enclosure'])) {
            $writer->setEnclosure((string) $options['enclosure']);
        }

        if (isset($options['use_bom'])) {
            $writer->setUseBOM((bool) $options['use_bom']);
        }
    }

    public function getType(): string
    {
        return 'csv';
    }
}
