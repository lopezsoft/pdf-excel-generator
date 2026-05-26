# Changelog

All notable changes to `pdf-excel-generator` will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.0.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [2.0.2] - 2026-05-26

### Added
- PDF document title injection: PDF viewers now show the real document name in the tab instead of "index.html"
- Title is auto-populated from filename on `save()` (e.g., `savePdf('invoice-123.pdf')` → title "invoice-123")
- `setDocumentTitle()` method on `PdfExporter` for manual control
- `documentTitle()` fluent method on `PdfExcelGenerator` facade
- Handles 3 HTML cases: replaces existing `<title>`, injects into `<head>`, or prepends minimal `<head>`

## [2.0.1] - 2026-05-26

### Fixed
- **CRITICAL:** Timeout errors were misclassified as `ChromeNotFoundException` because the error message contained "chrome" in the executable path
- Now correctly throws `ExportException` with actionable message: "Process timed out after X seconds. Try increasing timeout with ->timeout(120)"
- Added structured logging (`logger->error()`) for timeout events with context

## [2.0.0] - 2026-05-25

### ⚠️ Breaking Changes
- `AbstractExporter` constructor now requires `PathValidator` (nullable, backward compatible)
- `PdfExporter` constructor now accepts `PdfConfig`, `ChromePoolInterface`, `LoggerInterface` (all nullable)
- `ExcelExporter` constructor now accepts `ExcelConfig`, `WriterFactory` (all nullable)
- `AbstractExporter` now requires subclasses to implement `getExportType(): string`
- `ExcelExporter::populateSheet()` changed signature — returns `int` instead of `void`

### Added

#### Architecture (SOLID / Clean Code)
- **DIP**: All exporters accept dependencies via constructor injection (PathValidator, Config DTOs, ChromePool)
- **OCP**: `SpreadsheetWriterStrategy` interface + 4 implementations (Xlsx, Xls, Csv, Ods)
- **SRP**: `PdfConfig` and `ExcelConfig` readonly DTOs extract configuration from exporters
- **Template Method**: `validateExtension()` and `getExportType()` hooks in `AbstractExporter`
- `WriterFactory` — extensible factory for registering custom writer strategies
- Full DI registration in `PdfExcelGeneratorServiceProvider`

#### Security
- Path traversal prevention (dot segments `../`, `./`)
- Control character blocking (`\x00`–`\x1F`)
- Windows reserved filename blocking (CON, PRN, AUX, NUL, COM1-9, LPT1-9)
- Path length validation (max 255 characters configurable)
- Extension validation per exporter type (PDF vs Excel)

#### Performance
- `Worksheet::fromArray()` replaces manual cell loop (>10x faster, supports >26 columns)
- `setDataFromIterable()` / `dataFromIterable()` for streaming large datasets via generators
- ODS format support (OpenDocument Spreadsheet)

#### Observability
- PSR-3 `LoggerInterface` injection in `PdfExporter` (NullLogger fallback)
- Structured logging for ChromePool resolution decisions
- Events: `ExportStarted`, `PdfGenerated`, `ExcelGenerated`, `ExportFailed`
- `ExportException::withContext()` for structured error data (Sentry/Bugsnag)

#### Developer Experience
- `normalizeHtml()` now preserves `<pre>`, `<textarea>`, `<code>`, `<script>`, `<style>` content
- `normalizeHtml(false)` to disable normalization entirely
- `streamDownloadPdf()` and `streamDownloadExcel()` returning `StreamedResponse`
- Auto MIME type detection for xlsx/xls/csv/ods
- Fluent API: `landscape()`, `orientation()`, `scale()`, `timeout()`, `autoSize()`
- `FakePdfExporter` and `FakeExcelExporter` test doubles (no Chrome/PhpSpreadsheet needed)

#### CI/CD
- GitHub Actions CI with PHP 8.1/8.2/8.3 × Laravel 9/10/11 matrix
- PHPStan static analysis (level 6)
- Laravel Pint code style checks
- `.gitattributes` export-ignore for ~70% smaller Packagist distribution

#### Chrome Pool
- Non-blocking polling (200ms) for Chrome startup
- Exponential backoff (250ms → 500ms → 1s) for connection retries
- Graceful fallback to standalone mode when pool unavailable
- `ChromePoolInterface` via DIP in `PdfExporter`

### Changed
- `PathValidator` constructor now accepts allowed extensions arrays (DI)
- All `ExportException` factory methods auto-populate context
- `ExcelExporter::createWriter()` now delegates to `WriterFactory` (Strategy pattern)

### Security
- 35 dedicated security test cases in `PathValidatorSecurityTest`

## [1.2.9] - 2025-01-31

### Fixed
- **ChromePool:** Apply same open_basedir handling as PdfExporter
- ChromePool now validates Chrome path with error handler
- detectChromePath() respects open_basedir restrictions
- ChromePool trusts CHROME_PATH env when validation blocked

### Changed
- ChromePool::start() uses same validation logic as PdfExporter
- ChromePool::detectChromePath() handles open_basedir gracefully

## [1.2.8] - 2025-01-31

### Added
- ✅ **SOLUCIÓN DEFINITIVA para open_basedir documentada**
- Guía completa de instalación de Chrome con Puppeteer local
- Documentación actualizada en README.md con opción recomendada
- TROUBLESHOOTING.md mejorado con sección específica para Plesk/cPanel
- PLESK-CHROME-WORKAROUND.md con solución paso a paso probada

### Changed
- README.md ahora recomienda `npx @puppeteer/browsers install chrome@stable`
- Documentación clarifica que symlinks NO funcionan con open_basedir
- Guía de instalación reorganizada con opciones prioritizadas

### Fixed
- **CRÍTICO:** Documentado que Puppeteer v24+ requiere `@puppeteer/browsers`
- Instrucciones actualizadas para versiones modernas de Puppeteer
- Paths de ejemplo actualizados a estructura real de Chrome descargado

## [1.2.7] - 2025-01-31

### Fixed
- **CRITICAL:** Improved Chrome path validation for open_basedir environments
- Use custom error handler to safely check file_exists() without triggering exceptions
- Support symlinks detection with is_link() for /tmp/ workaround
- Trust explicitly configured CHROME_PATH when validation cannot run
- Allow Browsershot to validate Chrome during actual execution

### Changed
- Simplified validation logic to handle restricted server environments
- Better detection of symlinks vs real files
- More reliable handling of Plesk/cPanel open_basedir restrictions

## [1.2.6] - 2025-01-31

### Fixed
- **CRITICAL:** Handle `open_basedir` restrictions when checking Chrome path
- Skip file_exists() validation when open_basedir blocks access
- Allows using symlinks in `/tmp/` to bypass open_basedir restrictions
- Better error handling for restricted server environments

### Changed
- Chrome path validation now gracefully handles open_basedir errors
- Browsershot will provide more specific error if Chrome is truly missing

## [1.2.5] - 2025-10-31

### Fixed
- **CRITICAL:** Added additional Chrome flags for better server compatibility
- Added `--disable-gpu`, `--disable-software-rasterizer`, `--disable-extensions`, `--disable-setuid-sandbox`
- Improved error messages showing original Chrome execution error
- Better debugging information when Chrome path exists but execution fails

### Improved
- Error messages now include original exception details
- Suggests running Chrome as www-data user for debugging

## [1.2.4] - 2025-10-31

### Fixed
- **CRITICAL:** Added `--no-sandbox` and `--disable-dev-shm-usage` flags for Linux servers
- Chrome now works correctly on Ubuntu/Debian servers without X11
- Fixed "Chrome/Chromium not found" error on production servers
- Prevents shared memory errors on servers with limited /dev/shm

### Changed
- `PdfExporter` now automatically adds required Chrome flags for server environments
- Better compatibility with headless servers and Docker containers

## [1.2.3] - 2025-10-31

### Fixed
- **CRITICAL:** `PdfExporter` now automatically reads `chrome_path` from configuration
- Chrome path is now loaded from `config('pdf-excel-generator.chrome_path')` when not manually set
- Fixed issue where `CHROME_PATH` in `.env` was being ignored

### Improved
- Enhanced `ChromeNotFoundException` error messages with detailed diagnostics
- Error messages now show current configuration values (env and config)
- Added step-by-step installation instructions in error messages
- Error messages include common Chrome paths for Ubuntu/Debian

### Added
- `TROUBLESHOOTING.md` - Comprehensive troubleshooting guide
- `test-chrome-config.php` - Interactive diagnostic script that:
  - Verifies Chrome/Chromium installation
  - Checks environment variables and configuration
  - Tests file permissions and executability
  - Validates dependencies on Linux
  - Generates a test PDF to verify everything works
  - Provides specific recommendations based on findings
- Troubleshooting section in README with quick solutions
- Documentation for Ubuntu 22.04 server setup

### Changed
- Chrome path detection order: manual > config > auto-detection
- More informative error messages for debugging Chrome issues

## [1.2.2] - 2025-10-30

### Fixed
- **CRITICAL:** Background colors and images now render correctly in PDFs
- Added `showBackground(true)` to Browsershot configuration (was missing)
- HTML elements with `background-color`, `background-image`, etc. now display properly

### Added
- `printBackground(bool)` method to enable/disable background printing
- Backgrounds enabled by default for better visual fidelity
- Tests for background rendering (`BackgroundPrintTest`)
- README documentation for background printing with examples

### Changed
- PDFs now render backgrounds by default (matches browser print behavior)
- Can be disabled with `->printBackground(false)` if needed

## [1.2.1] - 2025-10-30

### Fixed
- **CRITICAL:** Fixed subdirectory creation when saving files with paths like `1/file.pdf`
- `PathValidator::sanitizeFilename()` now correctly preserves directory structure
- Files are now properly saved in nested subdirectories (e.g., `invoices/2025/10/invoice.pdf`)
- Handles both forward slashes (`/`) and backslashes (`\`) in paths
- Automatic directory creation now works for all export methods (PDF and Excel)

### Added
- Test for numeric subdirectory creation (`1/uuid.pdf` pattern)
- Tests for `sanitizeFilename()` subdirectory preservation
- Tests for backslash path handling

## [1.2.0] - 2025-10-30

### Added
- Chrome Pool configuration section in `config/pdf-excel-generator.php`
- New configuration options for Chrome Pool:
  - `chrome_pool.enabled` - Enable/disable Chrome Pool
  - `chrome_pool.debug_port` - Custom debug port (default: auto-select)
  - `chrome_pool.startup_timeout` - Timeout for Chrome startup (default: 5s)
  - `chrome_pool.connection_retries` - Connection retry attempts (default: 3)
  - `chrome_pool.auto_restart` - Auto-restart on crash (default: true)
- Environment variables support:
  - `CHROME_POOL_ENABLED`
  - `CHROME_POOL_DEBUG_PORT`
  - `CHROME_POOL_STARTUP_TIMEOUT`
  - `CHROME_POOL_CONNECTION_RETRIES`
  - `CHROME_POOL_AUTO_RESTART`
- `isEnabled()` method in `ChromePool` to check if pool is enabled
- Comprehensive configuration documentation in README
- Configuration table with all options and defaults

### Improved
- Chrome Pool now respects configuration settings
- Better error handling with configurable retries
- More control over pool behavior without code changes
- Prevents accidental pool usage in low-memory environments
- Production-ready with sensible defaults

### Changed
- Chrome Pool is now **disabled by default** (must be explicitly enabled)
- `start()` method now throws exception if pool is disabled in config

## [1.1.1] - 2025-10-30

### Added
- Automatic directory creation when saving files with subdirectories
- `ensureDirectoryExists()` method in `AbstractExporter` for recursive directory creation
- `DirectoryCreationTest` unit tests (8 test cases)
- README section explaining automatic directory creation

### Fixed
- Files can now be saved in nested paths without manually creating directories (e.g., `savePdf('docs/invoices/2025/invoice.pdf')`)
- Prevents "directory not found" errors when using subdirectories
- Works seamlessly with all configured disks (local, s3, public, etc.)

## [1.1.0] - 2025-10-30

### Added
- HTML normalization to reduce PDF size by 20-30% (inspired by CustomPdf)
- PDF header validation (`%PDF`) to detect corruption early
- `InvalidPdfException` for better error handling
- Custom margins support with `margins()` and `customMargins()` methods
- `ChromePool` service for high-concurrency scenarios (reduces generation time from 4s to 1.5s)
- `ChromePoolInterface` contract for extensibility
- Comprehensive unit tests (`PdfValidationTest` and `ExcelValidationTest`)
- Template Method pattern for content validation in `AbstractExporter`

### Improved
- `PdfExporter` now normalizes HTML before rendering (removes excessive whitespace from Blade templates)
- `AbstractExporter::save()` now validates generated content before saving
- README with optimization guidelines and Chrome Pool usage documentation
- Better error messages with hex dump for corrupted PDFs

### Fixed
- PDF corruption detection now happens before file is saved to disk
- Improved margin configuration (individual top/right/bottom/left support)

## [1.0.0] - 2025-10-30

### Added
- Initial release
- PDF generation from HTML using spatie/browsershot
- PDF generation from Blade templates
- Excel generation from data arrays using PhpSpreadsheet
- Fluent API for chaining operations
- Support for multiple storage disks
- URL generation for downloads
- Stream and download capabilities
- Comprehensive validation (path security, template existence)
- Custom exceptions hierarchy
- Laravel 9.x, 10.x, and 11.x support
- PHP 8.1+ support
- Complete test suite (unit and feature tests)
- PSR-4 autoloading
- PSR-12 code style

[Unreleased]: https://github.com/lopezsoft/pdf-excel-generator/compare/v1.2.6...HEAD
[1.2.6]: https://github.com/lopezsoft/pdf-excel-generator/compare/v1.2.5...v1.2.6
[1.2.5]: https://github.com/lopezsoft/pdf-excel-generator/compare/v1.2.4...v1.2.5
[1.2.4]: https://github.com/lopezsoft/pdf-excel-generator/compare/v1.2.3...v1.2.4
[1.2.3]: https://github.com/lopezsoft/pdf-excel-generator/compare/v1.2.2...v1.2.3
[1.2.2]: https://github.com/lopezsoft/pdf-excel-generator/compare/v1.2.1...v1.2.2
[1.2.1]: https://github.com/lopezsoft/pdf-excel-generator/compare/v1.2.0...v1.2.1
[1.2.0]: https://github.com/lopezsoft/pdf-excel-generator/compare/v1.1.1...v1.2.0
[1.1.1]: https://github.com/lopezsoft/pdf-excel-generator/compare/v1.1.0...v1.1.1
[1.1.0]: https://github.com/lopezsoft/pdf-excel-generator/releases/tag/v1.1.0
[1.0.0]: https://github.com/lopezsoft/pdf-excel-generator/releases/tag/v1.0.0
