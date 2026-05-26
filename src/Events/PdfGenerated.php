<?php

declare(strict_types=1);

namespace Lopezsoft\PdfExcelGenerator\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Evento emitido al generar un PDF exitosamente.
 *
 * Permite a los consumidores medir rendimiento y enrutar métricas
 * a servicios como Datadog, CloudWatch, etc.
 */
class PdfGenerated
{
    use Dispatchable;

    /**
     * @param int $durationMs Duración de la generación en milisegundos
     * @param bool $usedPool Si se usó Chrome Pool o modo standalone
     * @param string $filename Nombre del archivo generado
     * @param int $sizeBytes Tamaño del PDF en bytes
     */
    public function __construct(
        public readonly int $durationMs,
        public readonly bool $usedPool,
        public readonly string $filename = '',
        public readonly int $sizeBytes = 0,
    ) {}
}
