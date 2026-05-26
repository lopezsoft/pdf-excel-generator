<?php

declare(strict_types=1);

namespace Lopezsoft\PdfExcelGenerator\Config;

/**
 * Value Object para configuración de PDF.
 *
 * Encapsula las opciones de configuración del exportador PDF,
 * eliminando el uso de arrays mágicos (Clean Code).
 */
final class PdfConfig
{
    /**
     * @param array{top: int, right: int, bottom: int, left: int} $margins Márgenes en mm
     * @param string $orientation 'portrait' o 'landscape'
     * @param float $scale Escala de la página (0.1 a 2)
     * @param bool $printBackground Incluir fondos de página
     * @param int $timeout Timeout en segundos
     */
    public function __construct(
        public readonly array $margins = ['top' => 10, 'right' => 10, 'bottom' => 10, 'left' => 10],
        public readonly string $orientation = 'portrait',
        public readonly float $scale = 1.0,
        public readonly bool $printBackground = true,
        public readonly int $timeout = 120,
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
            margins: $config['margins'] ?? ['top' => 10, 'right' => 10, 'bottom' => 10, 'left' => 10],
            orientation: $config['orientation'] ?? 'portrait',
            scale: (float) ($config['scale'] ?? 1.0),
            printBackground: (bool) ($config['print_background'] ?? true),
            timeout: (int) ($config['timeout'] ?? 120),
        );
    }

    /**
     * Indica si la orientación es landscape.
     */
    public function isLandscape(): bool
    {
        return strtolower($this->orientation) === 'landscape';
    }
}
