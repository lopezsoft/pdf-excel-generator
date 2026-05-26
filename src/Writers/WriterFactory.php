<?php

declare(strict_types=1);

namespace Lopezsoft\PdfExcelGenerator\Writers;

use Lopezsoft\PdfExcelGenerator\Contracts\SpreadsheetWriterStrategy;
use Lopezsoft\PdfExcelGenerator\Exceptions\ExportException;

/**
 * Factory para crear Writer Strategies según el tipo.
 *
 * Centraliza la resolución de writers. Nuevos formatos se
 * registran aquí sin modificar ExcelExporter (OCP).
 */
final class WriterFactory
{
    /**
     * Strategies registradas por tipo.
     *
     * @var array<string, SpreadsheetWriterStrategy>
     */
    private array $strategies = [];

    public function __construct()
    {
        // Registrar estrategias por defecto
        $this->register(new XlsxWriterStrategy());
        $this->register(new XlsWriterStrategy());
        $this->register(new CsvWriterStrategy());
        $this->register(new OdsWriterStrategy());
    }

    /**
     * Registra una strategy para un tipo de writer.
     *
     * Permite extensión por el consumidor sin modificar el core.
     *
     * @param SpreadsheetWriterStrategy $strategy
     * @return self
     */
    public function register(SpreadsheetWriterStrategy $strategy): self
    {
        $this->strategies[$strategy->getType()] = $strategy;
        return $this;
    }

    /**
     * Resuelve la strategy para el tipo dado.
     *
     * @param string $type Tipo de writer (xlsx, xls, csv, ods)
     * @return SpreadsheetWriterStrategy
     * @throws ExportException Si el tipo no está registrado
     */
    public function resolve(string $type): SpreadsheetWriterStrategy
    {
        $normalizedType = strtolower($type);

        if (!isset($this->strategies[$normalizedType])) {
            $available = implode(', ', array_keys($this->strategies));
            throw ExportException::streamFailed(
                "Invalid writer type: '{$type}'. Available types: {$available}"
            );
        }

        return $this->strategies[$normalizedType];
    }

    /**
     * Retorna los tipos de writer disponibles.
     *
     * @return string[]
     */
    public function availableTypes(): array
    {
        return array_keys($this->strategies);
    }
}
