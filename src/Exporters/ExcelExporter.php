<?php

declare(strict_types=1);

namespace Lopezsoft\PdfExcelGenerator\Exporters;

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Writer\Xls;
use PhpOffice\PhpSpreadsheet\Writer\Csv;
use Lopezsoft\PdfExcelGenerator\Config\ExcelConfig;
use Lopezsoft\PdfExcelGenerator\Events\ExcelGenerated;
use Lopezsoft\PdfExcelGenerator\Events\ExportFailed;
use Lopezsoft\PdfExcelGenerator\Exceptions\ExportException;

/**
 * Exportador de Excel usando phpoffice/phpspreadsheet.
 *
 * Convierte arrays de datos a archivos Excel (XLSX, XLS, CSV).
 */
class ExcelExporter extends AbstractExporter
{
    /**
     * Constructor.
     *
     * @param \Lopezsoft\PdfExcelGenerator\Validators\PathValidator|null $pathValidator Validador de rutas (DIP)
     * @param ExcelConfig|null $excelConfig Configuración de Excel (VO)
     */
    public function __construct(
        ?\Lopezsoft\PdfExcelGenerator\Validators\PathValidator $pathValidator = null,
        ?ExcelConfig $excelConfig = null,
    )
    {
        parent::__construct($pathValidator);
        $config = $excelConfig ?? new ExcelConfig();
        $this->writerType = $config->writerType;
        $this->sheetTitle = $config->sheetTitle;
        $this->autoSize = $config->autoSize;
    }

    /**
     * Tipo de writer a usar (xlsx, xls, csv).
     */
    private string $writerType = 'xlsx';

    /**
     * Título de la hoja de cálculo.
     */
    private string $sheetTitle = 'Sheet1';

    /**
     * Opciones adicionales del writer.
     *
     * @var array<string, mixed>
     */
    private array $writerOptions = [];

    /**
     * Autosize de columnas.
     */
    private bool $autoSize = true;

    /**
     * Establece el tipo de writer.
     *
     * @param string $type xlsx, xls, o csv
     * @return self
     */
    public function setWriterType(string $type): self
    {
        $this->writerType = strtolower($type);
        return $this;
    }

    /**
     * Establece el título de la hoja.
     *
     * @param string $title
     * @return self
     */
    public function setSheetTitle(string $title): self
    {
        $this->sheetTitle = $title;
        return $this;
    }

    /**
     * Establece opciones del writer.
     *
     * @param array<string, mixed> $options
     * @return self
     */
    public function setWriterOptions(array $options): self
    {
        $this->writerOptions = $options;
        return $this;
    }

    /**
     * Habilita o deshabilita el auto-size de columnas.
     *
     * @param bool $autoSize
     * @return self
     */
    public function setAutoSize(bool $autoSize): self
    {
        $this->autoSize = $autoSize;
        return $this;
    }

    /**
     * {@inheritDoc}
     */
    public function validate(): bool
    {
        return !empty($this->data) && is_array($this->data);
    }

    /**
     * {@inheritDoc}
     */
    protected function getMissingDataType(): string
    {
        return 'data';
    }

    /**
     * {@inheritDoc}
     */
    protected function generate(): string
    {
        $startTime = hrtime(true);

        try {
            $spreadsheet = new Spreadsheet();
            $sheet = $spreadsheet->getActiveSheet();
            $sheet->setTitle($this->sheetTitle);

            // Insertar datos
            $this->populateSheet($sheet);

            // Aplicar auto-size de columnas si está habilitado
            if ($this->autoSize && !empty($this->data)) {
                $lastColumn = $sheet->getHighestColumn();
                foreach (range('A', $lastColumn) as $col) {
                    $sheet->getColumnDimension($col)->setAutoSize(true);
                }
            }

            // Crear writer según el tipo
            $writer = $this->createWriter($spreadsheet);

            // Aplicar opciones del writer
            $this->applyWriterOptions($writer);

            // Generar contenido en memoria
            ob_start();
            $writer->save('php://output');
            $content = ob_get_clean();

            if ($content === false) {
                throw ExportException::streamFailed('Failed to generate Excel content');
            }

            // US-17: Emitir evento de éxito
            $this->emitExcelGeneratedEvent($startTime, strlen($content));

            return $content;
        } catch (\Throwable $e) {
            $this->emitExcelFailedEvent($e->getMessage());
            throw ExportException::streamFailed($e->getMessage());
        }
    }

    /**
     * Llena la hoja con los datos.
     *
     * @param \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet
     * @return void
     */
    private function populateSheet($sheet): void
    {
        $rowIndex = 1;

        foreach ($this->data as $row) {
            $columnIndex = 'A';
            foreach ($row as $value) {
                $sheet->setCellValue($columnIndex . $rowIndex, $value);
                $columnIndex++;
            }
            $rowIndex++;
        }
    }

    /**
     * Crea el writer apropiado según el tipo.
     *
     * @param Spreadsheet $spreadsheet
     * @return \PhpOffice\PhpSpreadsheet\Writer\IWriter
     * @throws ExportException
     */
    private function createWriter(Spreadsheet $spreadsheet)
    {
        return match ($this->writerType) {
            'xlsx' => new Xlsx($spreadsheet),
            'xls' => new Xls($spreadsheet),
            'csv' => new Csv($spreadsheet),
            default => throw ExportException::streamFailed("Invalid writer type: {$this->writerType}"),
        };
    }

    /**
     * Aplica opciones al writer.
     *
     * @param mixed $writer
     * @return void
     */
    private function applyWriterOptions($writer): void
    {
        foreach ($this->writerOptions as $method => $value) {
            if (method_exists($writer, $method)) {
                $writer->{$method}($value);
            }
        }
    }

    /**
     * {@inheritDoc}
     */
    protected function getExportType(): string
    {
        return 'excel';
    }

    /**
     * {@inheritDoc}
     *
     * Valida que el archivo tenga extensión Excel permitida.
     */
    protected function validateExtension(string $filename): void
    {
        $this->pathValidator->validateExcelExtension($filename);
    }

    /**
     * US-17: Emite evento ExcelGenerated con métricas.
     *
     * @param int|float $startTime Tiempo de inicio (hrtime)
     * @param int $sizeBytes Tamaño del archivo en bytes
     */
    private function emitExcelGeneratedEvent(int|float $startTime, int $sizeBytes): void
    {
        try {
            $durationMs = (int) ((hrtime(true) - $startTime) / 1_000_000);
            event(new ExcelGenerated(
                durationMs: $durationMs,
                sizeBytes: $sizeBytes,
                rowCount: count($this->data ?? []),
            ));
        } catch (\Throwable) {
            // No fallar por eventos
        }
    }

    /**
     * US-17: Emite evento ExportFailed para Excel.
     *
     * @param string $reason Razón del fallo
     */
    private function emitExcelFailedEvent(string $reason): void
    {
        try {
            event(new ExportFailed(
                exportType: 'excel',
                reason: $reason,
            ));
        } catch (\Throwable) {
            // No fallar por eventos
        }
    }
}
