<?php

declare(strict_types=1);

namespace Lopezsoft\PdfExcelGenerator\Exporters;

use Spatie\Browsershot\Browsershot;
use Lopezsoft\PdfExcelGenerator\Config\PdfConfig;
use Lopezsoft\PdfExcelGenerator\Exceptions\ChromeNotFoundException;
use Lopezsoft\PdfExcelGenerator\Exceptions\ExportException;
use Lopezsoft\PdfExcelGenerator\Exceptions\InvalidPdfException;

/**
 * Exportador de PDFs usando spatie/browsershot.
 *
 * Convierte HTML a PDF usando Puppeteer/Chrome.
 */
class PdfExporter extends AbstractExporter
{
    /**
     * Path personalizado de Chrome.
     */
    private ?string $chromePath = null;

    /**
     * Opciones adicionales de Browsershot.
     *
     * @var array<string, mixed>
     */
    private array $options = [];

    /**
     * Configuración de PDF (Value Object).
     */
    private PdfConfig $pdfConfig;

    /**
     * Constructor.
     *
     * @param PathValidator|null $pathValidator Validador de rutas (DIP)
     * @param PdfConfig|null $pdfConfig Configuración de PDF (VO)
     */
    public function __construct(
        ?\Lopezsoft\PdfExcelGenerator\Validators\PathValidator $pathValidator = null,
        ?PdfConfig $pdfConfig = null,
    )
    {
        parent::__construct($pathValidator);
        $this->pdfConfig = $pdfConfig ?? new PdfConfig();
        $this->margins = $this->pdfConfig->margins;
        $this->printBackground = $this->pdfConfig->printBackground;
        $this->orientation = $this->pdfConfig->orientation;
        $this->scale = $this->pdfConfig->scale;
        $this->timeout = $this->pdfConfig->timeout;
    }

    /**
     * Márgenes del PDF.
     *
     * @var array{top: int, right: int, bottom: int, left: int}
     */
    private array $margins = [
        'top' => 10,
        'right' => 10,
        'bottom' => 10,
        'left' => 10,
    ];

    /**
     * Imprimir backgrounds (colores de fondo e imágenes de fondo).
     */
    private bool $printBackground = true;

    /**
     * Orientación de la página: 'portrait' o 'landscape'.
     */
    private string $orientation = 'portrait';

    /**
     * Escala de la página (0.1 a 2.0).
     */
    private float $scale = 1.0;

    /**
     * Timeout en segundos para la generación del PDF.
     */
    private int $timeout = 60;

    /**
     * Establece el path de Chrome.
     *
     * @param string|null $path
     * @return self
     */
    public function setChromePath(?string $path): self
    {
        $this->chromePath = $path;
        return $this;
    }

    /**
     * Establece opciones adicionales de Browsershot.
     *
     * @param array<string, mixed> $options
     * @return self
     */
    public function setOptions(array $options): self
    {
        $this->options = $options;
        return $this;
    }

    /**
     * Establece los márgenes del PDF.
     *
     * @param array{top: int, right: int, bottom: int, left: int} $margins
     * @return self
     */
    public function setMargins(array $margins): self
    {
        $this->margins = $margins;
        return $this;
    }

    /**
     * Habilita o deshabilita la impresión de backgrounds (colores e imágenes de fondo).
     *
     * Por defecto está habilitado (true) para que los colores de fondo se rendericen.
     * Si se deshabilita (false), los fondos se omiten (comportamiento clásico de impresión).
     *
     * @param bool $print
     * @return self
     */
    public function printBackground(bool $print = true): self
    {
        $this->printBackground = $print;
        return $this;
    }

    /**
     * Establece la orientación de la página.
     *
     * @param string $orientation 'portrait' o 'landscape'
     * @return self
     */
    public function setOrientation(string $orientation): self
    {
        $this->orientation = strtolower($orientation);
        return $this;
    }

    /**
     * Establece la escala de la página.
     *
     * @param float $scale Valor entre 0.1 y 2.0
     * @return self
     */
    public function setScale(float $scale): self
    {
        $this->scale = max(0.1, min(2.0, $scale));
        return $this;
    }

    /**
     * Establece el timeout para la generación del PDF.
     *
     * @param int $timeout Timeout en segundos (mínimo 1)
     * @return self
     */
    public function setTimeout(int $timeout): self
    {
        $this->timeout = max(1, $timeout);
        return $this;
    }

    /**
     * {@inheritDoc}
     */
    public function validate(): bool
    {
        return !empty($this->html);
    }

    /**
     * {@inheritDoc}
     */
    protected function getMissingDataType(): string
    {
        return 'html';
    }

    /**
     * {@inheritDoc}
     */
    protected function generate(): string
    {
        try {
            // Normalizar HTML antes de renderizar (reduce tamaño y espacios excesivos)
            $normalizedHtml = $this->normalizeHtml($this->html);
            
            $browsershot = Browsershot::html($normalizedHtml)
                ->format($this->format)
                ->margins(
                    $this->margins['top'],
                    $this->margins['right'],
                    $this->margins['bottom'],
                    $this->margins['left']
                )
                ->showBackground($this->printBackground)
                ->scale($this->scale)
                ->timeout($this->timeout)
                ->noSandbox() // Requerido para servidores Linux
                ->setOption('args', [
                    '--disable-dev-shm-usage',  // Previene errores de memoria compartida
                    '--disable-gpu',             // GPU no disponible en servidores
                    '--disable-software-rasterizer',
                    '--disable-extensions',
                    '--disable-setuid-sandbox',
                ]);

            // Configurar Chrome path: usar el especificado manualmente, o el de configuración, o detección automática
            $chromePath = $this->chromePath ?? config('pdf-excel-generator.chrome_path');
            
            if ($chromePath !== null) {
                // Solo validar si podemos acceder al path sin restricciones
                // En entornos con open_basedir, confiamos en el path configurado
                // y dejamos que Browsershot/Puppeteer valide durante la ejecución
                $canValidate = false;
                
                // Intentar verificar el archivo, pero solo si no hay restricciones
                set_error_handler(function() {}, E_WARNING);
                $exists = file_exists($chromePath);
                restore_error_handler();
                
                // Si file_exists funciona, validamos normalmente
                if ($exists || is_link($chromePath)) {
                    $canValidate = true;
                } else {
                    // Verificar si falló por open_basedir o porque realmente no existe
                    // Si el path está configurado explícitamente, asumimos que es válido
                    // (especialmente útil para symlinks en /tmp con restricciones)
                    $canValidate = false;
                }
                
                if ($canValidate && !$exists && !is_link($chromePath)) {
                    throw ChromeNotFoundException::invalidPath($chromePath);
                }
                
                $browsershot->setChromePath($chromePath);
            }

            // Aplicar orientación
            if (strtolower($this->orientation) === 'landscape') {
                $browsershot->landscape();
            }

            // Aplicar opciones adicionales
            foreach ($this->options as $method => $value) {
                if (method_exists($browsershot, $method)) {
                    $browsershot->{$method}($value);
                }
            }

            // En Windows, pdf() tiene problemas de encoding.
            // Usamos archivo temporal para garantizar integridad
            $tempFile = tempnam(sys_get_temp_dir(), 'pdf_') . '.pdf';
            
            try {
                $browsershot->save($tempFile);
                $content = file_get_contents($tempFile);
                
                if ($content === false) {
                    throw ExportException::streamFailed('Failed to read temporary PDF file');
                }
                
                return $content;
            } finally {
                if (file_exists($tempFile)) {
                    @unlink($tempFile);
                }
            }
        } catch (ChromeNotFoundException $e) {
            throw $e;
        } catch (\Throwable $e) {
            // Si Chrome no está instalado, Browsershot lanzará una excepción
            if (str_contains($e->getMessage(), 'chrome') || str_contains($e->getMessage(), 'chromium')) {
                // Mostrar más detalles del error para debugging
                $chromePath = $this->chromePath ?? config('pdf-excel-generator.chrome_path');
                $errorDetails = PHP_EOL . 'Original error: ' . $e->getMessage();
                
                if ($chromePath && file_exists($chromePath)) {
                    $errorDetails .= PHP_EOL . 'Chrome path exists but execution failed.';
                    $errorDetails .= PHP_EOL . 'Try running: sudo -u www-data ' . $chromePath . ' --version';
                }
                
                throw new ChromeNotFoundException(
                    ChromeNotFoundException::notInstalled()->getMessage() . $errorDetails,
                    500,
                    $e
                );
            }

            throw ExportException::streamFailed($e->getMessage());
        }
    }

    /**
     * {@inheritDoc}
     *
     * Valida que el archivo tenga extensión PDF permitida.
     */
    protected function validateExtension(string $filename): void
    {
        $this->pathValidator->validatePdfExtension($filename);
    }

    /**
     * Normaliza HTML eliminando espacios innecesarios.
     *
     * Puppeteer renderiza HTML más literalmente que mPDF, causando espacios excesivos
     * por la indentación de Blade. Esta normalización reduce tamaño y mejora renderizado.
     *
     * @param string $html HTML original
     * @return string HTML normalizado
     */
    private function normalizeHtml(string $html): string
    {
        // Remover espacios entre tags (Blade genera indentación excesiva)
        $html = preg_replace('/>\s+</', '><', $html);
        
        // Normalizar espacios múltiples a uno solo
        $html = preg_replace('/\s+/u', ' ', $html);
        
        // Remover espacio antes de tags de apertura/cierre
        $html = preg_replace('/ <(?=\w|\/)/u', '<', $html);
        
        return $html;
    }

    /**
     * {@inheritDoc}
     *
     * Valida que el PDF generado sea válido verificando su header.
     *
     * @param string $content
     * @throws InvalidPdfException
     */
    protected function validateGeneratedContent(string $content): void
    {
        parent::validateGeneratedContent($content);

        // Validar header PDF (%PDF-x.x)
        if (substr($content, 0, 4) !== '%PDF') {
            throw InvalidPdfException::invalidHeader($content);
        }

        // Validar tamaño mínimo (un PDF válido tiene al menos 100 bytes)
        if (strlen($content) < 100) {
            throw InvalidPdfException::invalidSize(strlen($content));
        }
    }
}
