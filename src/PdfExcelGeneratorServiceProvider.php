<?php

declare(strict_types=1);

namespace Lopezsoft\PdfExcelGenerator;

use Illuminate\Support\ServiceProvider;
use Lopezsoft\PdfExcelGenerator\Config\ExcelConfig;
use Lopezsoft\PdfExcelGenerator\Config\PdfConfig;
use Lopezsoft\PdfExcelGenerator\Validators\PathValidator;

/**
 * Service Provider para el paquete pdf-excel-generator.
 *
 * Registra el generador en el contenedor de Laravel y publica la configuración.
 */
class PdfExcelGeneratorServiceProvider extends ServiceProvider
{
    /**
     * Registra los servicios del paquete.
     *
     * @return void
     */
    public function register(): void
    {
        // Combinar configuración
        $this->mergeConfigFrom(
            __DIR__ . '/../config/pdf-excel-generator.php',
            'pdf-excel-generator'
        );

        // Registrar PathValidator con extensiones desde config (US-08)
        $this->app->singleton(PathValidator::class, function ($app) {
            $security = config('pdf-excel-generator.security', []);

            return new PathValidator(
                allowedPdfExtensions: $security['allowed_pdf_extensions'] ?? ['pdf'],
                allowedExcelExtensions: $security['allowed_excel_extensions'] ?? ['xlsx', 'xls', 'csv'],
            );
        });

        // Registrar Config DTOs (US-06, US-07)
        $this->app->singleton(PdfConfig::class, function ($app) {
            return PdfConfig::fromArray(config('pdf-excel-generator.pdf', []));
        });

        $this->app->singleton(ExcelConfig::class, function ($app) {
            return ExcelConfig::fromArray(config('pdf-excel-generator.excel', []));
        });

        // Registrar ChromePool como implementación de ChromePoolInterface (US-10)
        $this->app->singleton(
            \Lopezsoft\PdfExcelGenerator\Contracts\ChromePoolInterface::class,
            function ($app) {
                $pool = \Lopezsoft\PdfExcelGenerator\Services\ChromePool::getInstance();

                // Inyectar logger PSR-3 si está disponible
                if ($app->bound(\Psr\Log\LoggerInterface::class)) {
                    $pool->setLogger($app->make(\Psr\Log\LoggerInterface::class));
                }

                return $pool;
            }
        );

        // Registrar Exporters con DI completa (US-14)
        $this->app->bind(
            \Lopezsoft\PdfExcelGenerator\Exporters\PdfExporter::class,
            function ($app) {
                return new \Lopezsoft\PdfExcelGenerator\Exporters\PdfExporter(
                    pathValidator: $app->make(PathValidator::class),
                    pdfConfig: $app->make(PdfConfig::class),
                    chromePool: $app->make(\Lopezsoft\PdfExcelGenerator\Contracts\ChromePoolInterface::class),
                    logger: $app->make(\Psr\Log\LoggerInterface::class),
                );
            }
        );

        // Registrar WriterFactory como singleton (US-21)
        $this->app->singleton(
            \Lopezsoft\PdfExcelGenerator\Writers\WriterFactory::class,
            function () {
                return new \Lopezsoft\PdfExcelGenerator\Writers\WriterFactory();
            }
        );

        $this->app->bind(
            \Lopezsoft\PdfExcelGenerator\Exporters\ExcelExporter::class,
            function ($app) {
                return new \Lopezsoft\PdfExcelGenerator\Exporters\ExcelExporter(
                    pathValidator: $app->make(PathValidator::class),
                    excelConfig: $app->make(ExcelConfig::class),
                    writerFactory: $app->make(\Lopezsoft\PdfExcelGenerator\Writers\WriterFactory::class),
                );
            }
        );

        // Registrar el generador en el contenedor
        $this->app->singleton('pdf-excel-generator', function ($app) {
            return new PdfExcelGenerator(config('pdf-excel-generator', []));
        });

        // Alias para facilitar la inyección de dependencias
        $this->app->alias('pdf-excel-generator', PdfExcelGenerator::class);
    }

    /**
     * Bootstrap de los servicios del paquete.
     *
     * @return void
     */
    public function boot(): void
    {
        // Publicar configuración
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../config/pdf-excel-generator.php' => config_path('pdf-excel-generator.php'),
            ], 'pdf-excel-generator-config');
        }
    }

    /**
     * Obtiene los servicios proporcionados por el provider.
     *
     * @return array<int, string>
     */
    public function provides(): array
    {
        return [
            'pdf-excel-generator',
            PdfExcelGenerator::class,
        ];
    }
}
