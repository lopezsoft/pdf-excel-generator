<?php

declare(strict_types=1);

namespace Lopezsoft\PdfExcelGenerator\Writers;

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\IWriter;
use PhpOffice\PhpSpreadsheet\Writer\Ods;
use Lopezsoft\PdfExcelGenerator\Contracts\SpreadsheetWriterStrategy;

/**
 * Strategy para archivos ODS (OpenDocument Spreadsheet).
 *
 * Formato nuevo soportado por LibreOffice, Google Sheets y Apache OpenOffice.
 */
final class OdsWriterStrategy implements SpreadsheetWriterStrategy
{
    public function createWriter(Spreadsheet $spreadsheet): IWriter
    {
        return new Ods($spreadsheet);
    }

    public function applyOptions(IWriter $writer, array $options = []): void
    {
        // ODS tiene opciones limitadas en PhpSpreadsheet
    }

    public function getType(): string
    {
        return 'ods';
    }
}
