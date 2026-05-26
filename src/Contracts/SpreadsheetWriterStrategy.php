<?php

declare(strict_types=1);

namespace Lopezsoft\PdfExcelGenerator\Contracts;

use PhpOffice\PhpSpreadsheet\Spreadsheet;

/**
 * Strategy para creación de writers de spreadsheet.
 *
 * Implementa el patrón Strategy (GoF) para desacoplar
 * ExcelExporter de los writers concretos. Permite extender
 * formatos sin modificar el exportador (OCP).
 */
interface SpreadsheetWriterStrategy
{
    /**
     * Crea el writer para el spreadsheet dado.
     *
     * @param Spreadsheet $spreadsheet
     * @return \PhpOffice\PhpSpreadsheet\Writer\IWriter
     */
    public function createWriter(Spreadsheet $spreadsheet): \PhpOffice\PhpSpreadsheet\Writer\IWriter;

    /**
     * Aplica opciones específicas al writer.
     *
     * @param \PhpOffice\PhpSpreadsheet\Writer\IWriter $writer
     * @param array<string, mixed> $options
     * @return void
     */
    public function applyOptions(\PhpOffice\PhpSpreadsheet\Writer\IWriter $writer, array $options = []): void;

    /**
     * Retorna el tipo de writer (e.g., 'xlsx', 'xls', 'csv', 'ods').
     *
     * @return string
     */
    public function getType(): string;
}
