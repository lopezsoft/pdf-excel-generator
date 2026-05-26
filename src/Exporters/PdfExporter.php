<?php

declare(strict_types=1);

namespace Lopezsoft\PdfExcelGenerator\Exporters;

use Spatie\Browsershot\Browsershot;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Lopezsoft\PdfExcelGenerator\Config\PdfConfig;
use Lopezsoft\PdfExcelGenerator\Contracts\ChromePoolInterface;
use Lopezsoft\PdfExcelGenerator\Events\ExportFailed;
use Lopezsoft\PdfExcelGenerator\Events\PdfGenerated;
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
     * Pool de Chrome para reutilización de instancias (DIP).
     */
    private ?ChromePoolInterface $chromePool;

    /**
     * Indica si se usó el pool en la última generación.
     */
    private bool $usedPool = false;

    /**
     * US-23: Logger PSR-3 para trazabilidad.
     */
    private LoggerInterface $logger;

    /**
     * US-22: Flag para habilitar/deshabilitar normalización HTML.
     */
    private bool $normalizeHtmlEnabled = true;

    /**
     * Constructor.
     *
     * @param PathValidator|null $pathValidator Validador de rutas (DIP)
     * @param PdfConfig|null $pdfConfig Configuración de PDF (VO)
     * @param ChromePoolInterface|null $chromePool Pool de Chrome (DIP)
     * @param LoggerInterface|null $logger Logger PSR-3 (DIP)
     */
    public function __construct(
        ?\Lopezsoft\PdfExcelGenerator\Validators\PathValidator $pathValidator = null,
        ?PdfConfig $pdfConfig = null,
        ?ChromePoolInterface $chromePool = null,
        ?LoggerInterface $logger = null,
    )
    {
        parent::__construct($pathValidator);
        $this->pdfConfig = $pdfConfig ?? new PdfConfig();
        $this->chromePool = $chromePool;
        $this->logger = $logger ?? new NullLogger();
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
        $startTime = hrtime(true);
        $this->usedPool = false;

        try {
            // Normalizar HTML antes de renderizar (reduce tamaño y espacios excesivos)
            $normalizedHtml = $this->normalizeHtml($this->html);

            // Inyectar título del documento para que PDF viewers muestren el nombre real
            $normalizedHtml = $this->injectDocumentTitle($normalizedHtml);
            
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

            // US-10: Intentar usar Chrome Pool si está disponible
            $poolEndpoint = $this->resolvePoolEndpoint();

            if ($poolEndpoint !== null) {
                // Modo pool: conectar a Chrome existente via WebSocket
                $browsershot->setRemoteInstance('127.0.0.1', parse_url($poolEndpoint, PHP_URL_PORT) ?? 9222);
                $this->usedPool = true;
            } else {
                // Modo standalone: configurar Chrome path normalmente
                $chromePath = $this->chromePath ?? config('pdf-excel-generator.chrome_path');
                
                if ($chromePath !== null) {
                    // Solo validar si podemos acceder al path sin restricciones
                    set_error_handler(function() {}, E_WARNING);
                    $exists = file_exists($chromePath);
                    restore_error_handler();
                    
                    $canValidate = $exists || is_link($chromePath);
                    
                    if ($canValidate && !$exists && !is_link($chromePath)) {
                        throw ChromeNotFoundException::invalidPath($chromePath);
                    }
                    
                    $browsershot->setChromePath($chromePath);
                }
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

                // US-13: Emitir evento de éxito con métricas
                $this->emitGeneratedEvent($startTime, strlen($content));
                
                return $content;
            } finally {
                if (file_exists($tempFile)) {
                    @unlink($tempFile);
                }
            }
        } catch (ChromeNotFoundException $e) {
            $this->emitFailedEvent($e->getMessage());
            throw $e;
        } catch (\Throwable $e) {
            $message = $e->getMessage();

            // Detectar timeout — NO es un problema de Chrome no encontrado
            if (str_contains($message, 'exceeded the timeout') || str_contains($message, 'timed out')) {
                $this->logger->error('PDF generation: timeout exceeded', [
                    'timeout_seconds' => $this->timeout,
                    'error' => $message,
                ]);
                $this->emitFailedEvent($message);
                throw ExportException::saveFailed(
                    'PDF generation',
                    "Process timed out after {$this->timeout} seconds. "
                    . 'Try increasing timeout with ->timeout(120) or check if Chrome is responding. '
                    . 'Original: ' . $message
                )->withContext([
                    'timeout_seconds' => $this->timeout,
                    'chrome_path' => $this->chromePath ?? config('pdf-excel-generator.chrome_path'),
                ]);
            }

            // Chrome no instalado o no ejecutable
            if (str_contains($message, 'chrome') || str_contains($message, 'chromium')) {
                $chromePath = $this->chromePath ?? config('pdf-excel-generator.chrome_path');
                $errorDetails = PHP_EOL . 'Original error: ' . $message;
                
                if ($chromePath && file_exists($chromePath)) {
                    $errorDetails .= PHP_EOL . 'Chrome path exists but execution failed.';
                    $errorDetails .= PHP_EOL . 'Try running: sudo -u www-data ' . $chromePath . ' --version';
                }

                $exception = new ChromeNotFoundException(
                    ChromeNotFoundException::notInstalled()->getMessage() . $errorDetails,
                    500,
                    $e
                );
                $this->emitFailedEvent($exception->getMessage());
                throw $exception;
            }

            $this->emitFailedEvent($message);
            throw ExportException::streamFailed($message);
        }
    }

    /**
     * Resuelve el endpoint del Chrome Pool si está disponible.
     *
     * US-10: Intenta obtener el endpoint del pool con backoff.
     * Si falla, retorna null para degradar a modo standalone.
     *
     * @return string|null El endpoint WebSocket o null
     */
    private function resolvePoolEndpoint(): ?string
    {
        if ($this->chromePool === null) {
            $this->logger->debug('PDF generation: no ChromePool configured, using standalone mode');
            return null;
        }

        if (!$this->chromePool->isEnabled()) {
            $this->logger->debug('PDF generation: ChromePool disabled in config');
            return null;
        }

        $endpoint = $this->chromePool->getEndpointWithBackoff();

        if ($endpoint !== null) {
            $this->logger->info('PDF generation: using ChromePool', ['endpoint' => $endpoint]);
        } else {
            $this->logger->warning('PDF generation: ChromePool unavailable, falling back to standalone');
        }

        return $endpoint;
    }

    /**
     * US-13: Emite evento PdfGenerated con métricas de rendimiento.
     *
     * @param int|float $startTime Tiempo de inicio (hrtime)
     * @param int $sizeBytes Tamaño del PDF en bytes
     */
    private function emitGeneratedEvent(int|float $startTime, int $sizeBytes): void
    {
        try {
            $durationMs = (int) ((hrtime(true) - $startTime) / 1_000_000);
            event(new PdfGenerated(
                durationMs: $durationMs,
                usedPool: $this->usedPool,
                sizeBytes: $sizeBytes,
            ));
        } catch (\Throwable) {
            // No fallar por eventos — observabilidad no debe romper funcionalidad
        }
    }

    /**
     * US-13: Emite evento ExportFailed con contexto del error.
     *
     * @param string $reason Razón del fallo
     */
    private function emitFailedEvent(string $reason): void
    {
        try {
            event(new ExportFailed(
                exportType: 'pdf',
                reason: $reason,
                usedPool: $this->usedPool,
            ));
        } catch (\Throwable) {
            // No fallar por eventos
        }
    }

    /**
     * Establece el título del documento PDF.
     *
     * Se inyecta como <title> en el HTML, lo cual determina el nombre
     * que muestran los visores de PDF en la pestaña/título de ventana.
     * Si no se establece, se usa automáticamente el filename del save().
     *
     * @param string $title Título del documento
     * @return self
     */
    public function setDocumentTitle(string $title): self
    {
        $this->documentTitle = $title;
        return $this;
    }

    /**
     * Inyecta el título del documento en el HTML.
     *
     * Asegura que el PDF generado tenga un <title> apropiado,
     * de modo que los visores de PDF muestren el nombre real del documento
     * en lugar de "index.html" (que es el nombre del archivo temporal de Browsershot).
     *
     * @param string $html HTML normalizado
     * @return string HTML con <title> inyectado
     */
    private function injectDocumentTitle(string $html): string
    {
        if ($this->documentTitle === null || $this->documentTitle === '') {
            return $html;
        }

        $safeTitle = htmlspecialchars($this->documentTitle, ENT_QUOTES, 'UTF-8');

        // Caso 1: Ya existe un <title> → reemplazarlo
        if (preg_match('/<title\b[^>]*>.*?<\/title>/si', $html)) {
            return preg_replace(
                '/<title\b[^>]*>.*?<\/title>/si',
                "<title>{$safeTitle}</title>",
                $html,
                1
            );
        }

        // Caso 2: Existe <head> → inyectar <title> al inicio del <head>
        if (preg_match('/<head\b[^>]*>/si', $html)) {
            return preg_replace(
                '/(<head\b[^>]*>)/si',
                "$1<title>{$safeTitle}</title>",
                $html,
                1
            );
        }

        // Caso 3: No hay <head> → envolver con estructura mínima
        return "<head><title>{$safeTitle}</title></head>" . $html;
    }

    /**
     * {@inheritDoc}
     */
    protected function getExportType(): string
    {
        return 'pdf';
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
     * US-22: Habilita o deshabilita la normalización de HTML.
     *
     * @param bool $enabled
     * @return self
     */
    public function setNormalizeHtml(bool $enabled): self
    {
        $this->normalizeHtmlEnabled = $enabled;
        return $this;
    }

    /**
     * US-22: Normaliza HTML eliminando espacios innecesarios.
     *
     * Preserva el contenido de tags sensibles a whitespace:
     * <pre>, <textarea>, <code>, <script>, <style>.
     *
     * @param string $html HTML original
     * @return string HTML normalizado
     */
    private function normalizeHtml(string $html): string
    {
        if (!$this->normalizeHtmlEnabled) {
            return $html;
        }

        // Proteger contenido de tags sensibles a whitespace
        $preserveTags = ['pre', 'textarea', 'code', 'script', 'style'];
        $placeholders = [];
        $index = 0;

        foreach ($preserveTags as $tag) {
            $html = preg_replace_callback(
                "/<{$tag}(\b[^>]*)>(.*?)<\/{$tag}>/si",
                function ($matches) use (&$placeholders, &$index, $tag) {
                    $placeholder = "__PRESERVE_{$index}__";
                    $placeholders[$placeholder] = "<{$tag}{$matches[1]}>{$matches[2]}</{$tag}>";
                    $index++;
                    return $placeholder;
                },
                $html
            );
        }

        // Normalizar espacios en el HTML restante
        $html = preg_replace('/>\s+</', '><', $html);
        $html = preg_replace('/\s+/u', ' ', $html);
        $html = preg_replace('/ <(?=\w|\/)/u', '<', $html);

        // Restaurar contenido protegido
        foreach ($placeholders as $placeholder => $original) {
            $html = str_replace($placeholder, $original, $html);
        }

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
