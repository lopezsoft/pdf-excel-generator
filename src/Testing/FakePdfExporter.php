<?php

declare(strict_types=1);

namespace Lopezsoft\PdfExcelGenerator\Testing;

use Lopezsoft\PdfExcelGenerator\Contracts\ExporterInterface;
use Lopezsoft\PdfExcelGenerator\Contracts\ExportResultInterface;
use Lopezsoft\PdfExcelGenerator\Results\ExportResult;

/**
 * Test double para PdfExporter.
 *
 * No requiere Chrome/Puppeteer. Genera un PDF fake para tests.
 *
 * USO:
 * ```php
 * use Lopezsoft\PdfExcelGenerator\Testing\FakePdfExporter;
 *
 * $exporter = new FakePdfExporter();
 * $result = $exporter->setHtml('<h1>Test</h1>')->save('test.pdf');
 * $this->assertNotEmpty($result->getPath());
 * ```
 */
class FakePdfExporter implements ExporterInterface
{
    private ?string $html = null;
    private ?array $data = null;
    private string $format = 'A4';
    private string $disk = 'local';

    /** @var array<int, array{filename: string, content: string}> */
    private array $savedFiles = [];

    /** @var bool */
    private bool $shouldFail = false;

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
        $this->disk = $disk;
        return $this;
    }

    /**
     * {@inheritDoc}
     */
    public function validate(): bool
    {
        return $this->html !== null;
    }

    /**
     * {@inheritDoc}
     */
    public function save(string $filename): ExportResultInterface
    {
        if ($this->shouldFail) {
            throw new \RuntimeException('FakePdfExporter configured to fail');
        }

        $content = $this->stream();
        $this->savedFiles[] = ['filename' => $filename, 'content' => $content];

        return new ExportResult($filename, $this->disk, $filename);
    }

    /**
     * {@inheritDoc}
     */
    public function stream(): string
    {
        if ($this->shouldFail) {
            throw new \RuntimeException('FakePdfExporter configured to fail');
        }

        // Generar un PDF fake mínimo válido (%PDF header)
        return '%PDF-1.4 fake-content-for-testing-' . ($this->html ?? 'empty');
    }

    /**
     * Configura el fake para simular fallos.
     *
     * @param bool $shouldFail
     * @return self
     */
    public function shouldFail(bool $shouldFail = true): self
    {
        $this->shouldFail = $shouldFail;
        return $this;
    }

    /**
     * Retorna los archivos "guardados" durante el test.
     *
     * @return array<int, array{filename: string, content: string}>
     */
    public function getSavedFiles(): array
    {
        return $this->savedFiles;
    }

    /**
     * Verifica si un archivo fue guardado con el nombre dado.
     *
     * @param string $filename
     * @return bool
     */
    public function assertSaved(string $filename): bool
    {
        foreach ($this->savedFiles as $file) {
            if ($file['filename'] === $filename) {
                return true;
            }
        }
        return false;
    }

    /**
     * Resetea el estado del fake.
     *
     * @return self
     */
    public function reset(): self
    {
        $this->savedFiles = [];
        $this->shouldFail = false;
        $this->html = null;
        $this->data = null;
        return $this;
    }
}
