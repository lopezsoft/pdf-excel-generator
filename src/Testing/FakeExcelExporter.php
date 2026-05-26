<?php

declare(strict_types=1);

namespace Lopezsoft\PdfExcelGenerator\Testing;

use Lopezsoft\PdfExcelGenerator\Contracts\ExporterInterface;
use Lopezsoft\PdfExcelGenerator\Contracts\ExportResultInterface;
use Lopezsoft\PdfExcelGenerator\Results\ExportResult;

/**
 * Test double para ExcelExporter.
 *
 * No requiere PhpSpreadsheet. Genera contenido fake para tests.
 *
 * USO:
 * ```php
 * use Lopezsoft\PdfExcelGenerator\Testing\FakeExcelExporter;
 *
 * $exporter = new FakeExcelExporter();
 * $result = $exporter->setData([['A', 'B'], [1, 2]])->save('test.xlsx');
 * $this->assertNotEmpty($result->getPath());
 * ```
 */
class FakeExcelExporter implements ExporterInterface
{
    private ?string $html = null;
    private ?array $data = null;
    private string $format = 'A4';
    private string $disk = 'local';
    private string $writerType = 'xlsx';
    private string $sheetTitle = 'Sheet1';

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
        return !empty($this->data) && is_array($this->data);
    }

    /**
     * {@inheritDoc}
     */
    public function save(string $filename): ExportResultInterface
    {
        if ($this->shouldFail) {
            throw new \RuntimeException('FakeExcelExporter configured to fail');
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
            throw new \RuntimeException('FakeExcelExporter configured to fail');
        }

        // Generar contenido CSV fake (no requiere PhpSpreadsheet)
        $output = '';
        foreach ($this->data ?? [] as $row) {
            $output .= implode(',', array_map('strval', $row)) . "\n";
        }
        return $output;
    }

    /**
     * Establece el tipo de writer (para compatibilidad con API real).
     *
     * @param string $type
     * @return self
     */
    public function setWriterType(string $type): self
    {
        $this->writerType = $type;
        return $this;
    }

    /**
     * Establece el título de la hoja (para compatibilidad con API real).
     *
     * @param string $title
     * @return self
     */
    public function setSheetTitle(string $title): self
    {
        $this->sheetTitle = $title;
        return $this;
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
        $this->data = null;
        $this->html = null;
        return $this;
    }
}
