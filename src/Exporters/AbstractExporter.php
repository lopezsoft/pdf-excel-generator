<?php

declare(strict_types=1);

namespace Lopezsoft\PdfExcelGenerator\Exporters;

use Illuminate\Support\Facades\Storage;
use Lopezsoft\PdfExcelGenerator\Contracts\ExporterInterface;
use Lopezsoft\PdfExcelGenerator\Contracts\ExportResultInterface;
use Lopezsoft\PdfExcelGenerator\Events\ExportStarted;
use Lopezsoft\PdfExcelGenerator\Exceptions\ExportException;
use Lopezsoft\PdfExcelGenerator\Exceptions\InvalidPathException;
use Lopezsoft\PdfExcelGenerator\Exceptions\InvalidPdfException;
use Lopezsoft\PdfExcelGenerator\Results\ExportResult;
use Lopezsoft\PdfExcelGenerator\Validators\PathValidator;

/**
 * Clase abstracta base para exportadores.
 *
 * Implementa Template Method Pattern proporcionando lógica común
 * para todos los exportadores (PDF, Excel).
 */
abstract class AbstractExporter implements ExporterInterface
{
    /**
     * Contenido HTML a exportar.
     */
    protected ?string $html = null;

    /**
     * Datos para exportar (usado principalmente en Excel).
     *
     * @var array<int, array<int|string, mixed>>|null
     */
    protected ?array $data = null;

    /**
     * Formato del documento (A4, letter, etc.).
     */
    protected string $format = 'A4';

    /**
     * Disco de almacenamiento.
     */
    protected string $disk = 'local';

    /**
     * Título del documento (se inyecta como <title> en PDFs).
     *
     * Se establece automáticamente desde el filename en save().
     */
    protected ?string $documentTitle = null;

    /**
     * Validador de rutas.
     */
    protected PathValidator $pathValidator;

    /**
     * Constructor.
     *
     * @param PathValidator|null $pathValidator Validador de rutas (inyectable para DIP)
     */
    public function __construct(?PathValidator $pathValidator = null)
    {
        $this->pathValidator = $pathValidator ?? new PathValidator();
    }

    /**
     * {@inheritDoc}
     */
    public function setHtml(string $html): self
    {
        $this->html = $html;
        return $this;
    }

    /**
     * {@inheritDoc}
     */
    public function setData(array $data): self
    {
        $this->data = $data;
        return $this;
    }

    /**
     * {@inheritDoc}
     */
    public function setFormat(string $format): self
    {
        $this->format = $format;
        return $this;
    }

    /**
     * {@inheritDoc}
     */
    public function setDisk(string $disk): self
    {
        // Validar que el disco existe
        if (!array_key_exists($disk, config('filesystems.disks', []))) {
            throw ExportException::invalidDisk($disk);
        }

        $this->disk = $disk;
        return $this;
    }

    /**
     * {@inheritDoc}
     */
    public function save(string $filename): ExportResultInterface
    {
        $this->validateBeforeSave();

        // Sanitizar nombre de archivo
        $sanitizedFilename = $this->pathValidator->sanitizeFilename($filename);

        // Validar seguridad de la ruta
        $this->pathValidator->validateSecurePath($sanitizedFilename);

        // Validar extensión según el tipo de exportador (OCP + LSP)
        $this->validateExtension($sanitizedFilename);

        // Crear directorios si no existen
        $this->ensureDirectoryExists($sanitizedFilename);

        // US-17: Emitir evento de inicio de exportación
        $this->emitExportStarted($sanitizedFilename);

        // Establecer título del documento desde el filename (sin extensión)
        if ($this->documentTitle === null) {
            $basename = pathinfo($sanitizedFilename, PATHINFO_FILENAME);
            $this->documentTitle = $basename;
        }

        // Generar el contenido
        $content = $this->generate();

        // Validar integridad del contenido generado
        $this->validateGeneratedContent($content);

        // Guardar en el disco
        $saved = Storage::disk($this->disk)->put($sanitizedFilename, $content);

        if (!$saved) {
            throw ExportException::saveFailed($sanitizedFilename, 'Failed to write file to disk');
        }

        return new ExportResult($sanitizedFilename, $this->disk, $sanitizedFilename);
    }

    /**
     * {@inheritDoc}
     */
    public function stream(): string
    {
        $this->validateBeforeStream();

        return $this->generate();
    }

    /**
     * Genera el contenido del archivo.
     *
     * Template Method: debe ser implementado por las clases hijas.
     *
     * @return string Contenido binario del archivo
     * @throws ExportException
     */
    abstract protected function generate(): string;

    /**
     * Valida que la extensión del archivo sea correcta para este exportador.
     *
     * Hook polimórfico: cada exportador implementa su propia política (OCP + LSP).
     *
     * @param string $filename Nombre del archivo (ya sanitizado)
     * @return void
     * @throws InvalidPathException Si la extensión no es válida
     */
    abstract protected function validateExtension(string $filename): void;

    /**
     * Valida antes de guardar.
     *
     * Template Method: puede ser sobrescrito por las clases hijas.
     *
     * @throws ExportException
     */
    protected function validateBeforeSave(): void
    {
        if (!$this->validate()) {
            throw ExportException::missingData($this->getMissingDataType());
        }
    }

    /**
     * Valida antes de hacer stream.
     *
     * Template Method: puede ser sobrescrito por las clases hijas.
     *
     * @throws ExportException
     */
    protected function validateBeforeStream(): void
    {
        $this->validateBeforeSave();
    }

    /**
     * Obtiene el tipo de dato faltante.
     *
     * @return string
     */
    abstract protected function getMissingDataType(): string;

    /**
     * Valida el contenido generado.
     *
     * Template Method: puede ser sobrescrito por las clases hijas para validaciones específicas.
     *
     * @param string $content Contenido generado
     * @throws InvalidPdfException Si el contenido es inválido
     */
    protected function validateGeneratedContent(string $content): void
    {
        // Las clases hijas pueden sobrescribir este método para validaciones específicas
        // Por defecto, solo verificamos que no esté vacío
        if (empty($content)) {
            throw ExportException::streamFailed('Generated content is empty');
        }
    }

    /**
     * Asegura que el directorio de destino exista.
     *
     * Si el filename contiene directorios (ej: 'docs/invoice.pdf'),
     * crea automáticamente la estructura de carpetas en el disco.
     *
     * @param string $filename Ruta completa del archivo
     * @return void
     */
    protected function ensureDirectoryExists(string $filename): void
    {
        // Obtener el directorio del path
        $directory = dirname($filename);

        // Si es solo '.' significa que no hay subdirectorio
        if ($directory === '.' || $directory === '') {
            return;
        }

        // Verificar si el directorio ya existe
        $storage = Storage::disk($this->disk);
        
        if (!$storage->exists($directory)) {
            // Crear el directorio con permisos recursivos
            $storage->makeDirectory($directory);
        }
    }

    /**
     * Retorna el tipo de exportación para eventos.
     *
     * @return string 'pdf' o 'excel'
     */
    abstract protected function getExportType(): string;

    /**
     * US-17: Emite evento ExportStarted antes de la generación.
     *
     * @param string $filename Nombre del archivo destino
     */
    private function emitExportStarted(string $filename): void
    {
        try {
            event(new ExportStarted(
                exportType: $this->getExportType(),
                filename: $filename,
            ));
        } catch (\Throwable) {
            // No fallar por eventos
        }
    }
}
