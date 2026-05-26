<?php

declare(strict_types=1);

namespace Lopezsoft\PdfExcelGenerator\Exceptions;

/**
 * Excepción lanzada cuando una ruta de archivo es insegura.
 *
 * Previene ataques de directory traversal.
 */
class InvalidPathException extends GeneratorException
{
    /**
     * Crea una excepción para path inseguro (directory traversal).
     *
     * @param string $path
     * @return static
     */
    public static function directoryTraversal(string $path): static
    {
        return new static(
            "Insecure file path detected: {$path}. Path traversal is not allowed for security reasons.",
            403
        );
    }

    /**
     * Crea una excepción para extensión de archivo no permitida.
     *
     * @param string $extension
     * @param array<int, string> $allowed
     * @return static
     */
    public static function invalidExtension(string $extension, array $allowed): static
    {
        $allowedStr = implode(', ', $allowed);
        return new static(
            "Invalid file extension: {$extension}. Allowed extensions: {$allowedStr}",
            400
        );
    }

    /**
     * Crea una excepción para caracteres de control detectados en la ruta.
     *
     * @param string $path
     * @return static
     */
    public static function controlCharacters(string $path): static
    {
        return new static(
            "Control characters detected in file path: {$path}. Control characters are not allowed for security reasons.",
            400
        );
    }

    /**
     * Crea una excepción para ruta que excede la longitud máxima permitida.
     *
     * @param string $path
     * @param int $maxLength
     * @return static
     */
    public static function pathTooLong(string $path, int $maxLength): static
    {
        return new static(
            "File path exceeds maximum allowed length of {$maxLength} characters: {$path}",
            400
        );
    }

    /**
     * Crea una excepción para nombre de dispositivo reservado de Windows detectado.
     *
     * @param string $path
     * @return static
     */
    public static function reservedName(string $path): static
    {
        return new static(
            "Windows reserved device name detected in path: {$path}. Reserved names are not allowed for security reasons.",
            400
        );
    }

    /**
     * Crea una excepción para nombre de archivo vacío tras la sanitización.
     *
     * @return static
     */
    public static function emptyFilename(): static
    {
        return new static(
            'Filename is empty after sanitization. A valid filename is required.',
            400
        );
    }
}
