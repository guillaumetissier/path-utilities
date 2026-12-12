<?php

declare(strict_types=1);

namespace Guillaumetissier\PathUtilities\Tests;

use Guillaumetissier\PathUtilities\Path;
use Guillaumetissier\PathUtilities\PathPermissions;
use Guillaumetissier\PathUtilities\PathTimes;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PathTest extends TestCase
{
    private string $tmpDir;

    protected function setUp(): void
    {
        $this->tmpDir = sys_get_temp_dir().'/path_test';
        if (!is_dir($this->tmpDir)) {
            mkdir($this->tmpDir);
        }
        file_put_contents($this->tmpDir.'/file.txt', 'hello');
        mkdir($this->tmpDir.'/subdir');
    }

    protected function tearDown(): void
    {
        @unlink($this->tmpDir.'/file.txt');
        @rmdir($this->tmpDir.'/subdir');
        @rmdir($this->tmpDir);
    }

    public function testBasics(): void
    {
        $path = new Path($this->tmpDir.'/file.txt');
        $this->assertSame('file.txt', $path->basename());
        $this->assertSame('file', $path->filename());
        $this->assertSame('txt', $path->extension());
        $this->assertSame($this->tmpDir, $path->dirname());
        $this->assertTrue($path->exists());
        $this->assertTrue($path->isFile());
        $this->assertFalse($path->isDir());
        $this->assertFalse($path->isLink());
        $this->assertSame(5, $path->size());
    }

    public function testDir(): void
    {
        $path = new Path($this->tmpDir.'/subdir');
        $this->assertTrue($path->exists());
        $this->assertFalse($path->isFile());
        $this->assertTrue($path->isDir());
        $this->assertSame('subdir', $path->basename());
        $this->assertSame('subdir', $path->filename());
        $this->assertSame('', $path->extension());
    }

    #[DataProvider('dataAbsolutePath')]
    public function testAbsolutePath(string $path, bool $exceptionOnError, ?string $expected, bool $expectException): void
    {
        $path = new Path(str_replace('{tmp}', $this->tmpDir, $path), $exceptionOnError);

        if ($expectException) {
            $this->expectException(\RuntimeException::class);
        }

        $abs = $path->absolutePath();
        $this->assertSame(null === $expected ? null : str_replace('{tmp}', $this->tmpDir, $expected), $abs);
    }

    /**
     * @return array<string, array{string, bool, ?string, bool}>
     */
    public static function dataAbsolutePath(): array
    {
        return [
            'resolvable path' => ['{tmp}/../path_test/file.txt', false, '{tmp}/file.txt', false],
            'resolvable path, exception mode' => ['{tmp}/../path_test/file.txt', true, '{tmp}/file.txt', false],
            'missing path' => ['{tmp}/missing.txt', false, null, false],
            'missing path, exception mode' => ['{tmp}/missing.txt', true, null, true],
            'path with null byte' => ["{tmp}/file\0.txt", false, null, false],
            'path with null byte, exception mode' => ["{tmp}/file\0.txt", true, null, true],
            'empty path' => ['', false, null, false],
            'empty path, exception mode' => ['', true, null, true],
        ];
    }

    #[DataProvider('dataSize')]
    public function testSize(string $path, bool $exceptionOnError, ?int $expected, bool $expectException): void
    {
        $path = new Path(str_replace('{tmp}', $this->tmpDir, $path), $exceptionOnError);

        if ($expectException) {
            $this->expectException(\RuntimeException::class);
        }

        $this->assertSame($expected, $path->size());
    }

    /**
     * @return array<string, array{string, bool, ?int, bool}>
     */
    public static function dataSize(): array
    {
        return [
            'file' => ['{tmp}/file.txt', false, 5, false],
            'file, exception mode' => ['{tmp}/file.txt', true, 5, false],
            'directory' => ['{tmp}/subdir', false, null, false],
            'directory, exception mode' => ['{tmp}/subdir', true, null, true],
            'missing path' => ['{tmp}/missing.txt', false, null, false],
            'missing path, exception mode' => ['{tmp}/missing.txt', true, null, true],
        ];
    }

    #[DataProvider('dataFilename')]
    public function testFilename(string $path, string $expected): void
    {
        $this->assertSame($expected, (new Path($path))->filename());
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function dataFilename(): array
    {
        return [
            'simple file' => ['/a/file.txt', 'file'],
            'multiple extensions' => ['/a/archive.tar.gz', 'archive.tar'],
            'no extension' => ['/a/README', 'README'],
            'trailing dot' => ['/a/file.', 'file'],
            'hidden file' => ['/a/.bashrc', '.bashrc'],
            'hidden file, relative' => ['.bashrc', '.bashrc'],
            'hidden file with extension' => ['/a/.bashrc.bak', '.bashrc'],
            'current directory' => ['.', '.'],
            'parent directory' => ['..', '..'],
            'empty path' => ['', ''],
        ];
    }

    #[DataProvider('dataExtension')]
    public function testExtension(string $path, string $expected, ?bool $lowercase = null): void
    {
        $path = new Path($path);

        $this->assertSame($expected, null === $lowercase ? $path->extension() : $path->extension($lowercase));
    }

    /**
     * @return array<string, array{0: string, 1: string, 2?: bool}>
     */
    public static function dataExtension(): array
    {
        return [
            'simple file' => ['/a/file.txt', 'txt'],
            'uppercase extension' => ['/a/FILE.TXT', 'txt'],
            'uppercase extension, lowercased explicitly' => ['/a/FILE.TXT', 'txt', true],
            'uppercase extension, original case' => ['/a/FILE.TXT', 'TXT', false],
            'mixed case extension, original case' => ['/a/photo.JpEg', 'JpEg', false],
            'hidden file, original case' => ['/a/.Bashrc', '', false],
            'multiple extensions' => ['/a/archive.tar.gz', 'gz'],
            'no extension' => ['/a/README', ''],
            'trailing dot' => ['/a/file.', ''],
            'hidden file' => ['/a/.bashrc', ''],
            'hidden file, relative' => ['.bashrc', ''],
            'hidden file with extension' => ['/a/.bashrc.bak', 'bak'],
            'current directory' => ['.', ''],
            'parent directory' => ['..', ''],
            'empty path' => ['', ''],
        ];
    }

    public function testParent(): void
    {
        $path = new Path($this->tmpDir.'/file.txt');
        $this->assertSame($this->tmpDir, (string) $path->parent());
    }

    public function testPermissionsObject(): void
    {
        $path = new Path($this->tmpDir.'/file.txt');
        $this->assertInstanceOf(PathPermissions::class, $path->permissions());
    }

    public function testTimesObject(): void
    {
        $path = new Path($this->tmpDir.'/file.txt');
        $this->assertInstanceOf(PathTimes::class, $path->times());
    }

    public function testWithExceptionMode(): void
    {
        $this->assertInstanceOf(Path::class, (new Path($this->tmpDir.'/file.txt'))->withExceptionOnError());
    }
}
