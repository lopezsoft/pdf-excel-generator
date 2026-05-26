<?php

declare(strict_types=1);

namespace Lopezsoft\PdfExcelGenerator\Validators;

use Lopezsoft\PdfExcelGenerator\Exceptions\InvalidPathException;

/**
 * Validador de rutas de archivos.
 *
 * Previene ataques de directory traversal y valida extensiones permitidas.
 * Implementa el principio de Single Responsibility.
 */
class PathValidator
{
    /**
     * Nombres reservados en Windows (case-insensitive).
     */
    private const WINDOWS_RESERVED_NAMES = [
        'CON', 'PRN', 'AUX', 'NUL',
        'COM1', 'COM2', 'COM3', 'COM4', 'COM5', 'COM6', 'COM7', 'COM8', 'COM9',
        'LPT1', 'LPT2', 'LPT3', 'LPT4', 'LPT5', 'LPT6', 'LPT7', 'LPT8', 'LPT9',
    ];

    /**
     * @param array<int, string> $allowedPdfExtensions Extensiones permitidas para PDFs.
     * @param array<int, string> $allowedExcelExtensions Extensiones permitidas para Excel.
     * @param int $maxPathLength Longitud máxima permitida para una ruta.
     */
    public function __construct(
        private readonly array $allowedPdfExtensions = ['pdf'],
        private readonly array $allowedExcelExtensions = ['xlsx', 'xls', 'csv', 'ods'],
        private readonly int $maxPathLength = 255,
    ) {
    }

    /**
     * Valida que una ruta sea segura (sin directory traversal).
     *
     * @param string $path Ruta a validar
     * @return bool
     * @throws InvalidPathException
     */
    public function validateSecurePath(string $path): bool
    {
        // Bloquear caracteres de control (\x00–\x1F)
        if (preg_match('/[\x00-\x1F]/', $path) === 1) {
            throw InvalidPathException::controlCharacters($path);
        }

        // Validar longitud máxima de la ruta
        if (mb_strlen($path) > $this->maxPathLength) {
            throw InvalidPathException::pathTooLong($path, $this->maxPathLength);
        }

        // Normalizar la ruta
        $normalizedPath = str_replace('\\', '/', $path);

        // Verificar segmentos standalone '.' y '..' y secuencias de directory traversal
        $segments = explode('/', $normalizedPath);
        foreach ($segments as $segment) {
            if ($segment === '..' || $segment === '.') {
                throw InvalidPathException::directoryTraversal($path);
            }
        }

        // Verificar nombres reservados de Windows en cada segmento
        foreach ($segments as $segment) {
            $segmentName = strtoupper(pathinfo($segment, PATHINFO_FILENAME));
            if (in_array($segmentName, self::WINDOWS_RESERVED_NAMES, true)) {
                throw InvalidPathException::reservedName($path);
            }
        }

        return true;
    }

    /**
     * Valida que la extensión del archivo sea permitida para PDFs.
     *
     * @param string $filename Nombre del archivo
     * @return bool
     * @throws InvalidPathException
     */
    public function validatePdfExtension(string $filename): bool
    {
        return $this->validateExtension($filename, $this->allowedPdfExtensions);
    }

    /**
     * Valida que la extensión del archivo sea permitida para Excel.
     *
     * @param string $filename Nombre del archivo
     * @return bool
     * @throws InvalidPathException
     */
    public function validateExcelExtension(string $filename): bool
    {
        return $this->validateExtension($filename, $this->allowedExcelExtensions);
    }

    /**
     * Valida que la extensión del archivo esté en la lista de permitidas.
     *
     * @param string $filename Nombre del archivo
     * @param array<int, string> $allowedExtensions Extensiones permitidas
     * @return bool
     * @throws InvalidPathException
     */
    private function validateExtension(string $filename, array $allowedExtensions): bool
    {
        $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

        if (!in_array($extension, $allowedExtensions, true)) {
            throw InvalidPathException::invalidExtension($extension, $allowedExtensions);
        }

        return true;
    }

    /**
     * Sanitiza un nombre de archivo removiendo caracteres peligrosos.
     * Preserva la estructura de directorios en el path.
     *
     * @param string $filename Nombre del archivo (puede incluir subdirectorios)
     * @return string Nombre sanitizado con directorios preservados
     * @throws InvalidPathException Si el nombre de archivo resulta vacío tras la sanitización.
     */
    public function sanitizeFilename(string $filename): string
    {
        // Eliminar caracteres de control (\x00–\x1F)
        $filename = preg_replace('/[\x00-\x1F]/', '', $filename) ?? $filename;

        // Normalizar separadores de ruta
        $normalized = str_replace('\\', '/', $filename);

        // Separar directorio y archivo
        $directory = dirname($normalized);
        $basename = basename($normalized);

        // Sanitizar solo el basename (no el directorio)
        $pathinfo = pathinfo($basename);
        $name = $pathinfo['filename'] ?? '';
        $extension = $pathinfo['extension'] ?? '';

        // Permitir solo caracteres alfanuméricos, guiones, underscores y puntos en el nombre
        $name = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $name);

        // Sanitizar la extensión: lowercase, solo alfanuméricos
        $extension = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $extension) ?? $extension);

        // Validar que el nombre no esté vacío tras la sanitización
        if ($name === '' || $name === null) {
            throw InvalidPathException::emptyFilename();
        }

        $sanitizedBasename = $extension !== '' ? "{$name}.{$extension}" : $name;

        // Reconstruir el path completo
        if ($directory === '.' || $directory === '') {
            return $sanitizedBasename;
        }

        return "{$directory}/{$sanitizedBasename}";
    }
}
