<?php

declare(strict_types=1);

namespace Lopezsoft\PdfExcelGenerator\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Evento emitido cuando falla la generación de un export.
 *
 * Proporciona contexto enriquecido para logging y alertas.
 */
class ExportFailed
{
    use Dispatchable;

    /**
     * @param string $exportType Tipo de export ('pdf' o 'excel')
     * @param string $reason Razón del fallo
     * @param string $filename Nombre del archivo que se intentó generar
     * @param bool $usedPool Si se intentó usar Chrome Pool
     * @param array<string, mixed> $context Contexto adicional
     */
    public function __construct(
        public readonly string $exportType,
        public readonly string $reason,
        public readonly string $filename = '',
        public readonly bool $usedPool = false,
        public readonly array $context = [],
    ) {}
}
