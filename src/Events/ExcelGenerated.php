<?php

declare(strict_types=1);

namespace Lopezsoft\PdfExcelGenerator\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Evento emitido al generar un Excel exitosamente.
 *
 * Análogo a PdfGenerated, para métricas del exportador Excel.
 */
class ExcelGenerated
{
    use Dispatchable;

    /**
     * @param int $durationMs Duración de la generación en milisegundos
     * @param string $filename Nombre del archivo generado
     * @param int $sizeBytes Tamaño del archivo en bytes
     * @param int $rowCount Número de filas exportadas
     */
    public function __construct(
        public readonly int $durationMs,
        public readonly string $filename = '',
        public readonly int $sizeBytes = 0,
        public readonly int $rowCount = 0,
    ) {}
}
