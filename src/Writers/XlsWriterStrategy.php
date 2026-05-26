<?php

declare(strict_types=1);

namespace Lopezsoft\PdfExcelGenerator\Writers;

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\IWriter;
use PhpOffice\PhpSpreadsheet\Writer\Xls;
use Lopezsoft\PdfExcelGenerator\Contracts\SpreadsheetWriterStrategy;

/**
 * Strategy para archivos XLS (Excel 97-2003).
 */
final class XlsWriterStrategy implements SpreadsheetWriterStrategy
{
    public function createWriter(Spreadsheet $spreadsheet): IWriter
    {
        return new Xls($spreadsheet);
    }

    public function applyOptions(IWriter $writer, array $options = []): void
    {
        // XLS tiene opciones limitadas en PhpSpreadsheet
    }

    public function getType(): string
    {
        return 'xls';
    }
}
