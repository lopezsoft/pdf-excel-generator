# Guía de Migración 1.x → 2.0

## Compatibilidad

La versión 2.0 es **backward compatible en su API pública**. Si usas la Facade `PdfExcelGenerator` o inyectas a través del contenedor de Laravel, **no necesitas cambiar nada**.

Los breaking changes afectan solo a código que:
- Extiende `AbstractExporter` directamente
- Instancia `PdfExporter` o `ExcelExporter` con `new` manualmente
- Extiende `ExcelExporter::populateSheet()`

## Cambios requeridos

### 1. Subclases de `AbstractExporter`

Si tienes un exportador custom que extiende `AbstractExporter`, ahora debes implementar:

```php
// ANTES (1.x): No existía
// DESPUÉS (2.0): Requerido
protected function getExportType(): string
{
    return 'custom'; // 'pdf', 'excel', o tu tipo
}
```

### 2. Instanciación manual de exportadores

```php
// ANTES (1.x)
$exporter = new PdfExporter();

// DESPUÉS (2.0) - Funciona igual, todos los parámetros son nullable
$exporter = new PdfExporter(); // ✅ Backward compatible

// RECOMENDADO (2.0) - Usar DI del contenedor
$exporter = app(PdfExporter::class); // ✅ Con todas las dependencias
```

### 3. Writer types (Excel)

```php
// ANTES (1.x) - Solo xlsx, xls, csv
$gen->data($rows)->saveExcel('file.xlsx');

// DESPUÉS (2.0) - También soporta ODS
$gen->data($rows)->saveExcel('file.ods'); // ✅ Nuevo
```

## Nuevas features disponibles

### Fluent API extendida

```php
$gen->html($html)
    ->landscape()           // Nuevo
    ->scale(0.8)            // Nuevo
    ->timeout(120)          // Nuevo
    ->normalizeHtml(false)  // Nuevo
    ->savePdf('report.pdf');

$gen->data($rows)
    ->autoSize(true)        // Nuevo
    ->saveExcel('data.xlsx');
```

### Streaming para datasets grandes

```php
// Generadores/cursores sin cargar todo en memoria
$gen->dataFromIterable(
    User::cursor()->map(fn($u) => [$u->id, $u->name])
)->saveExcel('users.xlsx');
```

### Stream Download (sin guardar en disco)

```php
return $gen->html($html)->streamDownloadPdf('report.pdf');
return $gen->data($rows)->streamDownloadExcel('data.xlsx');
```

### Test doubles

```php
use Lopezsoft\PdfExcelGenerator\Testing\FakePdfExporter;
use Lopezsoft\PdfExcelGenerator\Testing\FakeExcelExporter;

// En tests — sin Chrome ni PhpSpreadsheet
$fake = new FakePdfExporter();
$result = $fake->setHtml('<h1>Test</h1>')->save('test.pdf');
$this->assertTrue($fake->assertSaved('test.pdf'));
```

### Eventos

```php
// Listener de ejemplo
Event::listen(PdfGenerated::class, function ($event) {
    Log::info("PDF generated in {$event->durationMs}ms, {$event->sizeBytes} bytes");
});
```

## Notas de rendimiento

- Excel: `fromArray()` reemplaza el loop manual — **>10x más rápido** con datasets grandes
- Excel: Soporte de >26 columnas (AA, AB, etc.) ahora funciona correctamente
- PDF: Chrome Pool con backoff exponencial reduce tiempos en alta concurrencia
