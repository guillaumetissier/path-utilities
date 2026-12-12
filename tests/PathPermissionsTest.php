<?php

declare(strict_types=1);

namespace Guillaumetissier\PathUtilities\Tests;

use Guillaumetissier\PathUtilities\PathPermissions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PathPermissionsTest extends TestCase
{
    private string $tmpDir;

    private string $tmpFile;

    protected function setUp(): void
    {
        $this->tmpDir = sys_get_temp_dir().'/path_permissions_test';
        if (!is_dir($this->tmpDir)) {
            mkdir($this->tmpDir);
        }

        $this->tmpFile = $this->tmpDir.'/file.txt';
        file_put_contents($this->tmpFile, 'hello');

        chmod($this->tmpFile, 0o644);
        chmod($this->tmpDir, 0o755);
        clearstatcache();
    }

    protected function tearDown(): void
    {
        @unlink($this->tmpFile);
        @rmdir($this->tmpDir);
    }

    /**
     * Replaces the {tmp} placeholder of a data provider path, and applies
     * the given mode to it when one is given.
     */
    private function resolve(string $path, ?int $mode = null): string
    {
        $path = str_replace('{tmp}', $this->tmpDir, $path);

        if (null !== $mode) {
            chmod($path, $mode);
            clearstatcache();
        }

        return $path;
    }

    // Unreadable or read-only modes are not tested: they do not apply to root (Docker, CI).
    #[DataProvider('dataIsReadable')]
    public function testIsReadable(string $path, bool $expected): void
    {
        $this->assertSame($expected, (new PathPermissions($this->resolve($path)))->isReadable());
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function dataIsReadable(): array
    {
        return [
            'file' => ['{tmp}/file.txt', true],
            'directory' => ['{tmp}', true],
            'missing path' => ['{tmp}/missing.txt', false],
            'empty path' => ['', false],
        ];
    }

    #[DataProvider('dataIsWritable')]
    public function testIsWritable(string $path, bool $expected): void
    {
        $this->assertSame($expected, (new PathPermissions($this->resolve($path)))->isWritable());
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function dataIsWritable(): array
    {
        return [
            'file' => ['{tmp}/file.txt', true],
            'directory' => ['{tmp}', true],
            'missing path' => ['{tmp}/missing.txt', false],
            'empty path' => ['', false],
        ];
    }

    #[DataProvider('dataIsExecutable')]
    public function testIsExecutable(string $path, ?int $mode, bool $expected): void
    {
        $this->assertSame($expected, (new PathPermissions($this->resolve($path, $mode)))->isExecutable());
    }

    /**
     * @return array<string, array{string, ?int, bool}>
     */
    public static function dataIsExecutable(): array
    {
        return [
            'file without execute bit' => ['{tmp}/file.txt', 0o644, false],
            'file with execute bit' => ['{tmp}/file.txt', 0o755, true],
            'missing path' => ['{tmp}/missing.txt', null, false],
        ];
    }

    #[DataProvider('dataRaw')]
    public function testRaw(string $path, ?int $mode, bool $exceptionOnError, ?int $expected, bool $expectException): void
    {
        $perm = new PathPermissions($this->resolve($path, $mode), $exceptionOnError);

        if ($expectException) {
            $this->expectException(\RuntimeException::class);
        }

        $this->assertSame($expected, $perm->raw());
    }

    /**
     * @return array<string, array{string, ?int, bool, ?int, bool}>
     */
    public static function dataRaw(): array
    {
        return [
            'file' => ['{tmp}/file.txt', 0o644, false, 0o100644, false],
            'file, exception mode' => ['{tmp}/file.txt', 0o644, true, 0o100644, false],
            'directory' => ['{tmp}', 0o755, false, 0o040755, false],
            'missing path' => ['{tmp}/missing.txt', null, false, null, false],
            'missing path, exception mode' => ['/non/existent/file', null, true, null, true],
        ];
    }

    #[DataProvider('dataOctal')]
    public function testOctal(string $path, ?int $mode, bool $exceptionOnError, ?string $expected, bool $expectException): void
    {
        $perm = new PathPermissions($this->resolve($path, $mode), $exceptionOnError);

        if ($expectException) {
            $this->expectException(\RuntimeException::class);
        }

        $this->assertSame($expected, $perm->octal());
    }

    /**
     * @return array<string, array{string, ?int, bool, ?string, bool}>
     */
    public static function dataOctal(): array
    {
        return [
            '0644' => ['{tmp}/file.txt', 0o644, false, '0644', false],
            '0755' => ['{tmp}/file.txt', 0o755, false, '0755', false],
            'setuid' => ['{tmp}/file.txt', 0o4755, false, '4755', false],
            'sticky directory' => ['{tmp}', 0o1777, false, '1777', false],
            'missing path' => ['{tmp}/missing.txt', null, false, null, false],
            'missing path, exception mode' => ['{tmp}/missing.txt', null, true, null, true],
        ];
    }

    #[DataProvider('dataSymbolic')]
    public function testSymbolic(string $path, ?int $mode, bool $exceptionOnError, ?string $expected, bool $expectException): void
    {
        $perm = new PathPermissions($this->resolve($path, $mode), $exceptionOnError);

        if ($expectException) {
            $this->expectException(\RuntimeException::class);
        }

        $this->assertSame($expected, $perm->symbolic());
    }

    /**
     * @return array<string, array{string, ?int, bool, ?string, bool}>
     */
    public static function dataSymbolic(): array
    {
        return [
            '0644' => ['{tmp}/file.txt', 0o644, false, 'rw-r--r--', false],
            '0755' => ['{tmp}/file.txt', 0o755, false, 'rwxr-xr-x', false],
            '0000' => ['{tmp}/file.txt', 0o000, false, '---------', false],
            '0777' => ['{tmp}/file.txt', 0o777, false, 'rwxrwxrwx', false],
            'setuid with execute' => ['{tmp}/file.txt', 0o4755, false, 'rwsr-xr-x', false],
            'setuid without execute' => ['{tmp}/file.txt', 0o4644, false, 'rwSr--r--', false],
            'setgid with execute' => ['{tmp}/file.txt', 0o2755, false, 'rwxr-sr-x', false],
            'setgid without execute' => ['{tmp}/file.txt', 0o2745, false, 'rwxr-Sr-x', false],
            'sticky with execute' => ['{tmp}/file.txt', 0o1777, false, 'rwxrwxrwt', false],
            'sticky without execute' => ['{tmp}/file.txt', 0o1776, false, 'rwxrwxrwT', false],
            'all special bits' => ['{tmp}/file.txt', 0o7777, false, 'rwsrwsrwt', false],
            'missing path' => ['{tmp}/missing.txt', null, false, null, false],
            'missing path, exception mode' => ['{tmp}/missing.txt', null, true, null, true],
        ];
    }

    // IDs can be 0 (root in Docker/CI, or always on Windows): they are compared with the real values.
    #[DataProvider('dataGroupId')]
    public function testGroupId(string $path, bool $exceptionOnError, bool $expectException): void
    {
        $path = $this->resolve($path);
        $perm = new PathPermissions($path, $exceptionOnError);

        if ($expectException) {
            $this->expectException(\RuntimeException::class);
        }

        $this->assertSame(file_exists($path) ? filegroup($path) : null, $perm->groupId());
    }

    /**
     * @return array<string, array{string, bool, bool}>
     */
    public static function dataGroupId(): array
    {
        return [
            'file' => ['{tmp}/file.txt', false, false],
            'file, exception mode' => ['{tmp}/file.txt', true, false],
            'missing path' => ['{tmp}/missing.txt', false, false],
            'missing path, exception mode' => ['{tmp}/missing.txt', true, true],
        ];
    }

    #[DataProvider('dataOwnerId')]
    public function testOwnerId(string $path, bool $exceptionOnError, bool $expectException): void
    {
        $path = $this->resolve($path);
        $perm = new PathPermissions($path, $exceptionOnError);

        if ($expectException) {
            $this->expectException(\RuntimeException::class);
        }

        $this->assertSame(file_exists($path) ? fileowner($path) : null, $perm->ownerId());
    }

    /**
     * @return array<string, array{string, bool, bool}>
     */
    public static function dataOwnerId(): array
    {
        return [
            'file' => ['{tmp}/file.txt', false, false],
            'file, exception mode' => ['{tmp}/file.txt', true, false],
            'missing path' => ['{tmp}/missing.txt', false, false],
            'missing path, exception mode' => ['{tmp}/missing.txt', true, true],
        ];
    }
}
