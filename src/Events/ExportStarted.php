<?php

declare(strict_types=1);

namespace Lopezsoft\PdfExcelGenerator\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Evento emitido al iniciar la exportación de un archivo.
 *
 * Se emite antes de la generación, útil para logging y
 * monitoreo de trabajos en cola.
 */
class ExportStarted
{
    use Dispatchable;

    /**
     * @param string $exportType Tipo de export ('pdf' o 'excel')
     * @param string $filename Nombre del archivo destino
     */
    public function __construct(
        public readonly string $exportType,
        public readonly string $filename,
    ) {}
}
