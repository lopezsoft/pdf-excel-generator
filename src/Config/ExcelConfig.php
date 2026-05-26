<?php

declare(strict_types=1);

namespace Lopezsoft\PdfExcelGenerator\Config;

/**
 * Value Object para configuración de Excel.
 *
 * Encapsula las opciones de configuración del exportador Excel,
 * eliminando el uso de arrays mágicos (Clean Code).
 */
final class ExcelConfig
{
    /**
     * @param string $sheetTitle Título predeterminado de la hoja
     * @param string $writerType Tipo de writer: xlsx, xls, csv
     * @param bool $autoSize Autosize de columnas
     */
    public function __construct(
        public readonly string $sheetTitle = 'Sheet1',
        public readonly string $writerType = 'xlsx',
        public readonly bool $autoSize = true,
    ) {}

    /**
     * Crea una instancia desde un array de configuración.
     *
     * @param array<string, mixed> $config
     * @return self
     */
    public static function fromArray(array $config): self
    {
        return new self(
            sheetTitle: $config['sheet_title'] ?? 'Sheet1',
            writerType: strtolower($config['writer_type'] ?? 'xlsx'),
            autoSize: (bool) ($config['auto_size'] ?? true),
        );
    }
}
