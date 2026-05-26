<?php

declare(strict_types=1);

namespace Lopezsoft\PdfExcelGenerator\Tests\Unit\Security;

use Lopezsoft\PdfExcelGenerator\Exceptions\InvalidPathException;
use Lopezsoft\PdfExcelGenerator\Validators\PathValidator;
use PHPUnit\Framework\TestCase;

/**
 * Security-focused test suite for PathValidator.
 *
 * Validates that the PathValidator correctly blocks path traversal attacks,
 * null byte injections, control character attacks, Windows reserved device
 * names, path length overflows, invalid extensions, and sanitization edge cases.
 */
class PathValidatorSecurityTest extends TestCase
{
    private PathValidator $validator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->validator = new PathValidator();
    }

    // ──────────────────────────────────────────────────────────────────────
    // Path Traversal Attacks
    // ──────────────────────────────────────────────────────────────────────

    /**
     * @dataProvider pathTraversalProvider
     */
    public function test_rejects_path_traversal_attacks(string $maliciousPath): void
    {
        $this->expectException(InvalidPathException::class);

        $this->validator->validateSecurePath($maliciousPath);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function pathTraversalProvider(): array
    {
        return [
            'unix passwd traversal'              => ['../etc/passwd'],
            'triple dot traversal'               => ['../../../etc/shadow'],
            'windows backslash traversal'        => ["..\\windows\\system32"],
            'mid-path traversal'                 => ['foo/../bar'],
            'standalone double dot'              => ['..'],
            'standalone single dot'              => ['.'],
            'dot segment in middle of path'      => ['path/./file.pdf'],
            'trailing dot segment'               => ['documents/reports/./'],
            'double dot after deep nesting'      => ['a/b/c/d/../../secret'],
            'backslash mid-path traversal'       => ["uploads\\..\\config"],
        ];
    }

    // ──────────────────────────────────────────────────────────────────────
    // Null Byte & Control Character Injection
    // ──────────────────────────────────────────────────────────────────────

    /**
     * @dataProvider controlCharacterProvider
     */
    public function test_rejects_control_character_injection(string $maliciousPath): void
    {
        $this->expectException(InvalidPathException::class);

        $this->validator->validateSecurePath($maliciousPath);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function controlCharacterProvider(): array
    {
        return [
            'null byte injection'                => ["file\x00.pdf"],
            'null byte mid-name'                 => ["report\x00.exe"],
            'newline injection (LF)'             => ["file\x0a.pdf"],
            'carriage return injection (CR)'     => ["file\x0d.pdf"],
            'tab character injection'            => ["file\x09.pdf"],
            'last control char 0x1F'             => ["file\x1F.pdf"],
            'bell character injection'           => ["file\x07.pdf"],
            'escape character injection'         => ["file\x1B.pdf"],
            'null byte in directory segment'     => ["docs/\x00hidden/file.pdf"],
            'CRLF injection in path'             => ["file\x0d\x0a.pdf"],
        ];
    }

    // ──────────────────────────────────────────────────────────────────────
    // Windows Reserved Device Names
    // ──────────────────────────────────────────────────────────────────────

    /**
     * @dataProvider windowsReservedNameProvider
     */
    public function test_rejects_windows_reserved_names(string $maliciousPath): void
    {
        $this->expectException(InvalidPathException::class);

        $this->validator->validateSecurePath($maliciousPath);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function windowsReservedNameProvider(): array
    {
        return [
            'CON device with pdf extension'   => ['CON.pdf'],
            'PRN device with pdf extension'   => ['PRN.pdf'],
            'AUX device with pdf extension'   => ['AUX.pdf'],
            'NUL device with pdf extension'   => ['NUL.pdf'],
            'COM1 serial port'                => ['COM1.pdf'],
            'COM9 serial port'                => ['COM9.xlsx'],
            'LPT1 printer port'              => ['LPT1.xlsx'],
            'LPT9 printer port'              => ['LPT9.csv'],
            'case insensitive con'            => ['con.PDF'],
            'mixed case CoN'                  => ['CoN.pdf'],
            'reserved name in subdirectory'   => ['documents/NUL.pdf'],
            'reserved name deep in path'      => ['a/b/COM1.xlsx'],
        ];
    }

    // ──────────────────────────────────────────────────────────────────────
    // Path Length Validation
    // ──────────────────────────────────────────────────────────────────────

    public function test_rejects_path_exceeding_max_length(): void
    {
        $longPath = str_repeat('a', 256) . '.pdf';

        $this->expectException(InvalidPathException::class);

        $this->validator->validateSecurePath($longPath);
    }

    public function test_accepts_path_at_exact_max_length(): void
    {
        // 255 - 4 (.pdf) = 251 chars for the name portion
        $path = str_repeat('a', 251) . '.pdf';
        $this->assertSame(255, mb_strlen($path));

        $this->assertTrue($this->validator->validateSecurePath($path));
    }

    public function test_rejects_path_one_char_over_max_length(): void
    {
        $path = str_repeat('a', 252) . '.pdf';
        $this->assertSame(256, mb_strlen($path));

        $this->expectException(InvalidPathException::class);

        $this->validator->validateSecurePath($path);
    }

    public function test_custom_max_path_length_is_enforced(): void
    {
        $validator = new PathValidator(maxPathLength: 50);
        $path = str_repeat('x', 51);

        $this->expectException(InvalidPathException::class);

        $validator->validateSecurePath($path);
    }

    public function test_accepts_path_within_custom_max_length(): void
    {
        $validator = new PathValidator(maxPathLength: 50);
        $path = str_repeat('x', 46) . '.pdf';
        $this->assertSame(50, mb_strlen($path));

        $this->assertTrue($validator->validateSecurePath($path));
    }

    // ──────────────────────────────────────────────────────────────────────
    // PDF Extension Validation
    // ──────────────────────────────────────────────────────────────────────

    public function test_pdf_validation_rejects_wrong_extension(): void
    {
        $this->expectException(InvalidPathException::class);

        $this->validator->validatePdfExtension('report.xlsx');
    }

    public function test_pdf_validation_accepts_correct_extension(): void
    {
        $this->assertTrue($this->validator->validatePdfExtension('report.pdf'));
    }

    public function test_pdf_validation_accepts_uppercase_extension(): void
    {
        $this->assertTrue($this->validator->validatePdfExtension('report.PDF'));
    }

    public function test_pdf_validation_rejects_no_extension(): void
    {
        $this->expectException(InvalidPathException::class);

        $this->validator->validatePdfExtension('report');
    }

    // ──────────────────────────────────────────────────────────────────────
    // Excel Extension Validation
    // ──────────────────────────────────────────────────────────────────────

    /**
     * @dataProvider validExcelExtensionProvider
     */
    public function test_excel_validation_accepts_valid_extensions(string $filename): void
    {
        $this->assertTrue($this->validator->validateExcelExtension($filename));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function validExcelExtensionProvider(): array
    {
        return [
            'xlsx extension' => ['data.xlsx'],
            'xls extension'  => ['data.xls'],
            'csv extension'  => ['data.csv'],
            'XLSX uppercase' => ['DATA.XLSX'],
        ];
    }

    public function test_excel_validation_rejects_pdf_extension(): void
    {
        $this->expectException(InvalidPathException::class);

        $this->validator->validateExcelExtension('data.pdf');
    }

    public function test_excel_validation_rejects_no_extension(): void
    {
        $this->expectException(InvalidPathException::class);

        $this->validator->validateExcelExtension('data');
    }

    // ──────────────────────────────────────────────────────────────────────
    // Custom Allowed Extensions via Constructor Injection
    // ──────────────────────────────────────────────────────────────────────

    public function test_custom_pdf_extensions_are_enforced(): void
    {
        $validator = new PathValidator(allowedPdfExtensions: ['pdf', 'ps']);

        $this->assertTrue($validator->validatePdfExtension('document.ps'));
        $this->assertTrue($validator->validatePdfExtension('document.pdf'));
    }

    public function test_custom_excel_extensions_are_enforced(): void
    {
        $validator = new PathValidator(allowedExcelExtensions: ['ods', 'csv']);

        $this->assertTrue($validator->validateExcelExtension('sheet.ods'));

        $this->expectException(InvalidPathException::class);
        $validator->validateExcelExtension('sheet.xlsx');
    }

    // ──────────────────────────────────────────────────────────────────────
    // Filename Sanitization
    // ──────────────────────────────────────────────────────────────────────

    public function test_sanitize_strips_control_characters(): void
    {
        $sanitized = $this->validator->sanitizeFilename("file\x00name\x0a.pdf");

        $this->assertSame('filename.pdf', $sanitized);
    }

    public function test_sanitize_lowercases_extension(): void
    {
        $sanitized = $this->validator->sanitizeFilename('Report.PDF');

        $this->assertSame('Report.pdf', $sanitized);
    }

    public function test_sanitize_replaces_special_characters_in_name(): void
    {
        $sanitized = $this->validator->sanitizeFilename('my@file#name!.pdf');

        $this->assertSame('my_file_name_.pdf', $sanitized);
    }

    public function test_sanitize_throws_on_empty_filename_after_strip(): void
    {
        $this->expectException(InvalidPathException::class);

        // A filename with no basename part results in empty name after sanitization
        $this->validator->sanitizeFilename('.pdf');
    }

    public function test_sanitize_throws_on_only_control_characters(): void
    {
        $this->expectException(InvalidPathException::class);

        $this->validator->sanitizeFilename("\x00\x01\x02");
    }

    public function test_sanitize_preserves_directory_structure(): void
    {
        $sanitized = $this->validator->sanitizeFilename('docs/reports/file.pdf');

        $this->assertSame('docs/reports/file.pdf', $sanitized);
    }

    public function test_sanitize_normalizes_backslash_to_forward_slash(): void
    {
        $sanitized = $this->validator->sanitizeFilename("docs\\reports\\file.pdf");

        $this->assertSame('docs/reports/file.pdf', $sanitized);
    }

    public function test_sanitize_handles_file_without_extension(): void
    {
        $sanitized = $this->validator->sanitizeFilename('README');

        $this->assertSame('README', $sanitized);
    }

    // ──────────────────────────────────────────────────────────────────────
    // Valid Paths (Acceptance Tests)
    // ──────────────────────────────────────────────────────────────────────

    /**
     * @dataProvider validPathProvider
     */
    public function test_accepts_valid_secure_paths(string $validPath): void
    {
        $this->assertTrue($this->validator->validateSecurePath($validPath));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function validPathProvider(): array
    {
        return [
            'simple filename'         => ['invoice.pdf'],
            'with subdirectory'       => ['documents/invoice.pdf'],
            'deep nesting'            => ['a/b/c/d/report.pdf'],
            'uuid filename'           => ['e3efe7ab-b028-11f0-be83-d843ae899220.pdf'],
            'numeric directory'       => ['1/2/3/file.xlsx'],
            'hyphenated segments'     => ['my-docs/my-report.pdf'],
            'underscore segments'     => ['my_docs/my_report.pdf'],
            'mixed separators valid'  => ['reports/2024/Q1/summary.csv'],
        ];
    }

    // ──────────────────────────────────────────────────────────────────────
    // Edge Cases & Combined Attack Vectors
    // ──────────────────────────────────────────────────────────────────────

    public function test_rejects_null_byte_with_traversal_combined(): void
    {
        $this->expectException(InvalidPathException::class);

        // Control character check fires before traversal check
        $this->validator->validateSecurePath("../\x00etc/passwd");
    }

    public function test_rejects_traversal_with_backslash_encoding(): void
    {
        $this->expectException(InvalidPathException::class);

        $this->validator->validateSecurePath("uploads\\..\\..\\etc\\passwd");
    }

    public function test_empty_path_is_accepted_as_secure(): void
    {
        // An empty string has no traversal, no control chars, no reserved names
        $this->assertTrue($this->validator->validateSecurePath(''));
    }

    public function test_path_with_only_forward_slashes_is_accepted(): void
    {
        // Segments are all empty strings — no '..' or '.' detected
        $this->assertTrue($this->validator->validateSecurePath('foo/bar/baz'));
    }

    public function test_multibyte_characters_counted_correctly_for_length(): void
    {
        // Ensure mb_strlen counts characters, not bytes
        $validator = new PathValidator(maxPathLength: 10);
        // 5 multibyte chars (é = 2 bytes each in UTF-8) + '.pdf' = 9 chars
        $path = str_repeat('é', 5) . '.pdf';
        $this->assertSame(9, mb_strlen($path));

        $this->assertTrue($validator->validateSecurePath($path));
    }

    public function test_multibyte_path_exceeding_char_limit_is_rejected(): void
    {
        $validator = new PathValidator(maxPathLength: 10);
        // 8 multibyte chars + '.pdf' = 12 chars
        $path = str_repeat('é', 8) . '.pdf';
        $this->assertSame(12, mb_strlen($path));

        $this->expectException(InvalidPathException::class);

        $validator->validateSecurePath($path);
    }

    public function test_exception_code_is_403_for_directory_traversal(): void
    {
        try {
            $this->validator->validateSecurePath('../etc/passwd');
            $this->fail('Expected InvalidPathException was not thrown.');
        } catch (InvalidPathException $e) {
            $this->assertSame(403, $e->getCode());
        }
    }

    public function test_exception_code_is_400_for_control_characters(): void
    {
        try {
            $this->validator->validateSecurePath("file\x00.pdf");
            $this->fail('Expected InvalidPathException was not thrown.');
        } catch (InvalidPathException $e) {
            $this->assertSame(400, $e->getCode());
        }
    }

    public function test_exception_code_is_400_for_reserved_name(): void
    {
        try {
            $this->validator->validateSecurePath('CON.pdf');
            $this->fail('Expected InvalidPathException was not thrown.');
        } catch (InvalidPathException $e) {
            $this->assertSame(400, $e->getCode());
        }
    }
}
