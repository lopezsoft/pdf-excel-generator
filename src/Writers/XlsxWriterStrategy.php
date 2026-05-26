<?php

declare(strict_types=1);

namespace Lopezsoft\PdfExcelGenerator\Writers;

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\IWriter;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Lopezsoft\PdfExcelGenerator\Contracts\SpreadsheetWriterStrategy;

/**
 * Strategy para archivos XLSX (Office Open XML).
 */
final class XlsxWriterStrategy implements SpreadsheetWriterStrategy
{
    public function createWriter(Spreadsheet $spreadsheet): IWriter
    {
        return new Xlsx($spreadsheet);
    }

    public function applyOptions(IWriter $writer, array $options = []): void
    {
        if (!$writer instanceof Xlsx) {
            return;
        }

        if (isset($options['pre_calculate_formulas'])) {
            $writer->setPreCalculateFormulas((bool) $options['pre_calculate_formulas']);
        }
    }

    public function getType(): string
    {
        return 'xlsx';
    }
}
