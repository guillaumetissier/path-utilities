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
        if (!is_dir($this->tmpDir.'/subdir')) {
            mkdir($this->tmpDir.'/subdir');
        }
        // Symbolic links may be unavailable (e.g. Windows without the privilege): tests using them are skipped.
        if (!is_link($this->tmpDir.'/link.txt')) {
            @symlink($this->tmpDir.'/file.txt', $this->tmpDir.'/link.txt');
        }
    }

    protected function tearDown(): void
    {
        @unlink($this->tmpDir.'/link.txt');
        @unlink($this->tmpDir.'/file.txt');
        @rmdir($this->tmpDir.'/subdir');
        @rmdir($this->tmpDir);
    }

    /**
     * Replaces the {tmp} placeholder of a data provider path, and skips the
     * test when the path uses the symbolic link and it could not be created.
     */
    private function resolve(string $path): string
    {
        $path = str_replace('{tmp}', $this->tmpDir, $path);

        if (str_contains($path, 'link.txt') && !is_link($path)) {
            $this->markTestSkipped('Symbolic links are not available on this system.');
        }

        return $path;
    }

    #[DataProvider('dataOf')]
    public function testOf(string $path, ?bool $exceptionOnError, ?int $expectedSize, bool $expectException): void
    {
        $path = $this->resolve($path);
        $instance = null === $exceptionOnError ? Path::of($path) : Path::of($path, $exceptionOnError);

        $this->assertSame($path, (string) $instance);

        // The exception mode is applied: size() fails on a missing path.
        if ($expectException) {
            $this->expectException(\RuntimeException::class);
        }

        $this->assertSame($expectedSize, $instance->size());
    }

    /**
     * @return array<string, array{string, ?bool, ?int, bool}>
     */
    public static function dataOf(): array
    {
        return [
            'file' => ['{tmp}/file.txt', null, 5, false],
            'missing path, default mode' => ['{tmp}/missing.txt', null, null, false],
            'missing path, exception mode disabled' => ['{tmp}/missing.txt', false, null, false],
            'missing path, exception mode' => ['{tmp}/missing.txt', true, null, true],
            'empty path' => ['', null, null, false],
        ];
    }

    #[DataProvider('dataCwd')]
    public function testCwd(?bool $exceptionOnError, bool $deleteCwd, bool $expectException): void
    {
        $originalCwd = (string) getcwd();

        try {
            if ($deleteCwd) {
                if ('Windows' === PHP_OS_FAMILY) {
                    $this->markTestSkipped('The current working directory cannot be deleted on Windows.');
                }
                mkdir($this->tmpDir.'/deleted');
                chdir($this->tmpDir.'/deleted');
                rmdir($this->tmpDir.'/deleted');
                $this->expectException(\RuntimeException::class);
            }

            $cwd = null === $exceptionOnError ? Path::cwd() : Path::cwd($exceptionOnError);

            $this->assertSame($originalCwd, (string) $cwd);

            // The exception mode is applied: size() fails on a directory.
            if ($expectException) {
                $this->expectException(\RuntimeException::class);
            }

            $this->assertNull($cwd->size());
        } finally {
            chdir($originalCwd);
        }
    }

    /**
     * @return array<string, array{?bool, bool, bool}>
     */
    public static function dataCwd(): array
    {
        return [
            'default mode' => [null, false, false],
            'exception mode disabled' => [false, false, false],
            'exception mode' => [true, false, true],
            'deleted working directory' => [null, true, true],
        ];
    }

    #[DataProvider('dataTempDir')]
    public function testTempDir(?bool $exceptionOnError, bool $expectException): void
    {
        $tempDir = null === $exceptionOnError ? Path::tempDir() : Path::tempDir($exceptionOnError);

        $this->assertSame(sys_get_temp_dir(), (string) $tempDir);
        $this->assertTrue($tempDir->isDir());

        // The exception mode is applied: size() fails on a directory.
        if ($expectException) {
            $this->expectException(\RuntimeException::class);
        }

        $this->assertNull($tempDir->size());
    }

    /**
     * @return array<string, array{?bool, bool}>
     */
    public static function dataTempDir(): array
    {
        return [
            'default mode' => [null, false],
            'exception mode disabled' => [false, false],
            'exception mode' => [true, true],
        ];
    }

    #[DataProvider('dataWithExceptionOnError')]
    public function testWithExceptionOnError(?bool $exceptionOnError, bool $expectException): void
    {
        $original = new Path($this->tmpDir.'/missing.txt');
        $path = null === $exceptionOnError
            ? $original->withExceptionOnError()
            : $original->withExceptionOnError($exceptionOnError);

        $this->assertNotSame($original, $path);
        $this->assertSame((string) $original, (string) $path);

        if ($expectException) {
            $this->expectException(\RuntimeException::class);
        }

        $this->assertNull($path->size());
    }

    /**
     * @return array<string, array{?bool, bool}>
     */
    public static function dataWithExceptionOnError(): array
    {
        return [
            'default argument enables exception mode' => [null, true],
            'exception mode enabled' => [true, true],
            'exception mode disabled' => [false, false],
        ];
    }

    #[DataProvider('dataParent')]
    public function testParent(string $path, bool $exceptionOnError, string $expected): void
    {
        $parent = (new Path($path, $exceptionOnError))->parent();

        $this->assertSame($expected, (string) $parent);

        // The parent keeps the exception mode: it is never a regular file, so size() fails.
        if ($exceptionOnError) {
            $this->expectException(\RuntimeException::class);
        }

        $this->assertNull($parent->size());
    }

    /**
     * @return array<string, array{string, bool, string}>
     */
    public static function dataParent(): array
    {
        return [
            'file' => ['/a/b/file.txt', false, '/a/b'],
            'file, exception mode' => ['/a/b/file.txt', true, '/a/b'],
            'trailing slash' => ['/a/b/', false, '/a'],
            'relative file' => ['file.txt', false, '.'],
            'file at root' => ['/file', false, '/'],
            'root' => ['/', false, '/'],
            'parent reference is not resolved' => ['/a/b/..', false, '/a/b'],
        ];
    }

    #[DataProvider('dataNormalize')]
    public function testNormalize(string $os, string $path, bool $exceptionOnError, string $expected): void
    {
        // Normalisation follows the host operating system: each case only runs on its own.
        if (('Windows' === $os) !== ('Windows' === PHP_OS_FAMILY)) {
            $this->markTestSkipped("This case only applies on $os.");
        }

        $normalized = (new Path($path, $exceptionOnError))->normalize();

        $this->assertSame($expected, (string) $normalized);

        // The normalized path keeps the exception mode: it is never a regular file here, so size() fails.
        if ($exceptionOnError) {
            $this->expectException(\RuntimeException::class);
        }

        $this->assertNull($normalized->size());
    }

    /**
     * @return array<string, array{string, string, bool, string}>
     */
    public static function dataNormalize(): array
    {
        return [
            'current and parent references' => ['Unix', '/a/./b/../c//d', false, '/a/c/d'],
            'current and parent references, exception mode' => ['Unix', '/a/./b/../c//d', true, '/a/c/d'],
            'trailing slash' => ['Unix', '/a/b/', false, '/a/b'],
            'repeated slashes' => ['Unix', '//a///b', false, '/a/b'],
            'root' => ['Unix', '/', false, '/'],
            'parent of root' => ['Unix', '/..', false, '/'],
            'above root' => ['Unix', '/a/../../b', false, '/b'],
            'relative' => ['Unix', 'a/b/..', false, 'a'],
            'relative, leading current reference' => ['Unix', './a/./b', false, 'a/b'],
            'relative, resolves to nothing' => ['Unix', 'a/..', false, '.'],
            'current directory' => ['Unix', '.', false, '.'],
            'relative, leading parent reference' => ['Unix', '../a', false, '../a'],
            'relative, above start' => ['Unix', 'a/../../b', false, '../b'],
            'relative, only parent references' => ['Unix', '../../', false, '../..'],
            'backslash is not a separator' => ['Unix', 'a\\b/c/..', false, 'a\\b'],
            'empty path' => ['Unix', '', false, ''],
            'drive, current and parent references' => ['Windows', 'C:\\a\\.\\b\\..\\c', false, 'C:\\a\\c'],
            'drive, slashes' => ['Windows', 'C:/a//b/', false, 'C:\\a\\b'],
            'drive root' => ['Windows', 'C:\\', false, 'C:\\'],
            'drive, above root' => ['Windows', 'C:\\..\\a', false, 'C:\\a'],
            'drive-relative' => ['Windows', 'C:a\\..\\b', false, 'C:b'],
            'UNC path' => ['Windows', '\\\\server\\share\\a\\..\\b', false, '\\\\server\\share\\b'],
            'UNC root' => ['Windows', '\\\\server\\share\\..', false, '\\\\server\\share'],
            'root of current drive' => ['Windows', '\\a\\..', false, '\\'],
            'relative, above start, Windows' => ['Windows', 'a\\..\\..\\b', false, '..\\b'],
            'empty path, Windows' => ['Windows', '', false, ''],
        ];
    }

    #[DataProvider('dataIsAbsolute')]
    public function testIsAbsolute(string $os, string $path, bool $expected): void
    {
        // Parsing follows the host operating system: each case only runs on its own.
        if (('Windows' === $os) !== ('Windows' === PHP_OS_FAMILY)) {
            $this->markTestSkipped("This case only applies on $os.");
        }

        $this->assertSame($expected, (new Path($path))->isAbsolute());
    }

    /**
     * @return array<string, array{string, string, bool}>
     */
    public static function dataIsAbsolute(): array
    {
        return [
            'absolute' => ['Unix', '/a/b', true],
            'root' => ['Unix', '/', true],
            'absolute with parent reference' => ['Unix', '/../a', true],
            'relative' => ['Unix', 'a/b', false],
            'relative, current reference' => ['Unix', './a', false],
            'relative, parent reference' => ['Unix', '../a', false],
            'backslash is not a separator' => ['Unix', '\\a', false],
            'windows drive is not special' => ['Unix', 'C:/a', false],
            'empty path' => ['Unix', '', false],
            'drive, backslash' => ['Windows', 'C:\\a', true],
            'drive, slash' => ['Windows', 'C:/a', true],
            'drive root' => ['Windows', 'C:\\', true],
            'UNC path' => ['Windows', '\\\\server\\share\\a', true],
            'UNC root' => ['Windows', '\\\\server\\share', true],
            'root of current drive' => ['Windows', '\\a', false],
            'drive-relative' => ['Windows', 'C:a', false],
            'relative, Windows' => ['Windows', 'a\\b', false],
            'empty path, Windows' => ['Windows', '', false],
        ];
    }

    #[DataProvider('dataIsRelative')]
    public function testIsRelative(string $os, string $path, bool $expected): void
    {
        if (('Windows' === $os) !== ('Windows' === PHP_OS_FAMILY)) {
            $this->markTestSkipped("This case only applies on $os.");
        }

        $this->assertSame($expected, (new Path($path))->isRelative());
    }

    /**
     * @return array<string, array{string, string, bool}>
     */
    public static function dataIsRelative(): array
    {
        return [
            'relative' => ['Unix', 'a/b', true],
            'relative, parent reference' => ['Unix', '../a', true],
            'absolute' => ['Unix', '/a/b', false],
            'root' => ['Unix', '/', false],
            'empty path' => ['Unix', '', true],
            'relative, Windows' => ['Windows', 'a\\b', true],
            'root of current drive' => ['Windows', '\\a', true],
            'drive-relative' => ['Windows', 'C:a', true],
            'drive' => ['Windows', 'C:\\a', false],
            'UNC path' => ['Windows', '\\\\server\\share\\a', false],
        ];
    }

    #[DataProvider('dataRelativeTo')]
    public function testRelativeTo(string $os, string $path, string $base, bool $baseAsPath, bool $exceptionOnError, ?string $expected): void
    {
        if (('Windows' === $os) !== ('Windows' === PHP_OS_FAMILY)) {
            $this->markTestSkipped("This case only applies on $os.");
        }

        if (null === $expected) {
            $this->expectException(\InvalidArgumentException::class);
        }

        $relative = (new Path($path, $exceptionOnError))->relativeTo($baseAsPath ? new Path($base) : $base);

        $this->assertSame($expected, (string) $relative);

        // The result keeps the exception mode of the path: it does not exist here, so size() fails.
        if ($exceptionOnError) {
            $this->expectException(\RuntimeException::class);
        }

        $this->assertNull($relative->size());
    }

    /**
     * @return array<string, array{string, string, string, bool, bool, ?string}>
     */
    public static function dataRelativeTo(): array
    {
        return [
            'sibling directory' => ['Unix', '/a/b/c', '/a/d', false, false, '../b/c'],
            'sibling directory, base as Path' => ['Unix', '/a/b/c', '/a/d', true, false, '../b/c'],
            'sibling directory, exception mode' => ['Unix', '/a/b/c', '/a/d', false, true, '../b/c'],
            'descendant' => ['Unix', '/a/b/c', '/a', false, false, 'b/c'],
            'ancestor' => ['Unix', '/a', '/a/b/c', false, false, '../..'],
            'same path' => ['Unix', '/a/b', '/a/b', false, false, '.'],
            'from root' => ['Unix', '/a/b', '/', false, false, 'a/b'],
            'to root' => ['Unix', '/', '/a/b', false, false, '../..'],
            'paths are normalized' => ['Unix', '/a/./b/../c/', '/a//d/', false, false, '../c'],
            'case matters' => ['Unix', '/a/B', '/a/b', false, false, '../B'],
            'relative paths' => ['Unix', 'a/b', 'a/c', false, false, '../b'],
            'relative path above base' => ['Unix', '../x', 'a', false, false, '../../x'],
            'relative to current directory' => ['Unix', 'a/b', '.', false, false, 'a/b'],
            'absolute and relative' => ['Unix', '/a', 'a', false, false, null],
            'relative and absolute' => ['Unix', 'a', '/a', false, false, null],
            'base goes further up' => ['Unix', 'x', '../b', false, false, null],
            'drive' => ['Windows', 'C:\\a\\b\\c', 'C:\\a\\d', false, false, '..\\b\\c'],
            'drive, slashes' => ['Windows', 'C:/a/b', 'C:/a', false, false, 'b'],
            'drive, case is ignored' => ['Windows', 'c:\\A\\b', 'C:\\a', false, false, 'b'],
            'UNC paths' => ['Windows', '\\\\server\\share\\a', '\\\\server\\share\\b', false, false, '..\\a'],
            'different drives' => ['Windows', 'C:\\a', 'D:\\a', false, false, null],
            'different UNC shares' => ['Windows', '\\\\server\\one\\a', '\\\\server\\two\\a', false, false, null],
            'drive and UNC' => ['Windows', 'C:\\a', '\\\\server\\share\\a', false, false, null],
        ];
    }

    /**
     * @param list<Path|string> $segments
     */
    #[DataProvider('dataJoin')]
    public function testJoin(string $os, string $path, array $segments, bool $exceptionOnError, string $expected): void
    {
        if (('Windows' === $os) !== ('Windows' === PHP_OS_FAMILY)) {
            $this->markTestSkipped("This case only applies on $os.");
        }

        $joined = (new Path($path, $exceptionOnError))->join(...$segments);

        $this->assertSame($expected, (string) $joined);

        // The result keeps the exception mode of the path: it does not exist here, so size() fails.
        if ($exceptionOnError) {
            $this->expectException(\RuntimeException::class);
        }

        $this->assertNull($joined->size());
    }

    /**
     * @return array<string, array{string, string, list<Path|string>, bool, string}>
     */
    public static function dataJoin(): array
    {
        return [
            'one segment' => ['Unix', '/a', ['b'], false, '/a/b'],
            'one segment, exception mode' => ['Unix', '/a', ['b'], true, '/a/b'],
            'several segments' => ['Unix', '/a', ['b', 'c', 'd.txt'], false, '/a/b/c/d.txt'],
            'Path segment' => ['Unix', '/a', [new Path('b/c')], false, '/a/b/c'],
            'separators between segments' => ['Unix', '/a/', ['/b/', 'c'], false, '/a/b/c'],
            'absolute segment is appended' => ['Unix', '/a', ['/b'], false, '/a/b'],
            'root' => ['Unix', '/', ['a'], false, '/a'],
            'relative path' => ['Unix', 'a', ['b'], false, 'a/b'],
            'empty path' => ['Unix', '', ['a', 'b'], false, 'a/b'],
            'empty segments are ignored' => ['Unix', '/a', ['', 'b', ''], false, '/a/b'],
            'no segment' => ['Unix', '/a/', [], false, '/a/'],
            'parent references are kept' => ['Unix', '/a', ['..', 'b'], false, '/a/../b'],
            'backslash is not a separator' => ['Unix', 'a\\', ['b'], false, 'a\\/b'],
            'drive' => ['Windows', 'C:\\a', ['b', 'c.txt'], false, 'C:\\a\\b\\c.txt'],
            'drive root' => ['Windows', 'C:\\', ['a'], false, 'C:\\a'],
            'slashes and backslashes' => ['Windows', 'C:/a/', ['\\b\\', '/c'], false, 'C:/a/b\\c'],
            'drive alone stays drive-relative' => ['Windows', 'C:', ['a'], false, 'C:a'],
            'UNC path' => ['Windows', '\\\\server\\share', ['a'], false, '\\\\server\\share\\a'],
        ];
    }

    #[DataProvider('dataWithExtension')]
    public function testWithExtension(string $os, string $path, string $extension, bool $exceptionOnError, ?string $expected): void
    {
        if (('Windows' === $os) !== ('Windows' === PHP_OS_FAMILY)) {
            $this->markTestSkipped("This case only applies on $os.");
        }

        if (null === $expected) {
            $this->expectException(\InvalidArgumentException::class);
        }

        $result = (new Path($path, $exceptionOnError))->withExtension($extension);

        $this->assertSame($expected, (string) $result);

        // The result keeps the exception mode of the path: it does not exist here, so size() fails.
        if ($exceptionOnError) {
            $this->expectException(\RuntimeException::class);
        }

        $this->assertNull($result->size());
    }

    /**
     * @return array<string, array{string, string, string, bool, ?string}>
     */
    public static function dataWithExtension(): array
    {
        return [
            'replace' => ['Unix', '/a/report.txt', 'md', false, '/a/report.md'],
            'replace, exception mode' => ['Unix', '/a/report.txt', 'md', true, '/a/report.md'],
            'leading dot is ignored' => ['Unix', '/a/report.txt', '.md', false, '/a/report.md'],
            'add' => ['Unix', '/a/README', 'md', false, '/a/README.md'],
            'remove' => ['Unix', '/a/report.txt', '', false, '/a/report'],
            'remove, no extension' => ['Unix', '/a/README', '', false, '/a/README'],
            'only the last extension' => ['Unix', '/a/archive.tar.gz', 'bz2', false, '/a/archive.tar.bz2'],
            'case is kept' => ['Unix', '/a/photo.jpeg', 'JPG', false, '/a/photo.JPG'],
            'trailing dot' => ['Unix', '/a/file.', 'txt', false, '/a/file.txt'],
            'hidden file' => ['Unix', '/a/.bashrc', 'bak', false, '/a/.bashrc.bak'],
            'hidden file with extension' => ['Unix', '/a/.bashrc.bak', 'old', false, '/a/.bashrc.old'],
            'dot in a directory name' => ['Unix', '/a.d/file', 'txt', false, '/a.d/file.txt'],
            'trailing separator' => ['Unix', '/a/dir/', 'd', false, '/a/dir.d'],
            'relative file' => ['Unix', 'file.txt', 'md', false, 'file.md'],
            'backslash is not a separator' => ['Unix', 'a\\b.txt', 'md', false, 'a\\b.md'],
            'empty path' => ['Unix', '', 'md', false, null],
            'root' => ['Unix', '/', 'md', false, null],
            'current directory' => ['Unix', '.', 'md', false, null],
            'parent directory' => ['Unix', '/a/..', 'md', false, null],
            'separator in extension' => ['Unix', '/a/report.txt', 'b/md', false, null],
            'drive' => ['Windows', 'C:\\a\\report.txt', 'md', false, 'C:\\a\\report.md'],
            'slashes' => ['Windows', 'C:/a.d/report', 'md', false, 'C:/a.d/report.md'],
            'drive-relative' => ['Windows', 'C:report.txt', 'md', false, 'C:report.md'],
            'root of current drive' => ['Windows', '\\report.txt', 'md', false, '\\report.md'],
            'drive root' => ['Windows', 'C:\\', 'md', false, null],
            'drive alone' => ['Windows', 'C:', 'md', false, null],
            'backslash in extension' => ['Windows', 'C:\\a.txt', 'b\\md', false, null],
        ];
    }

    #[DataProvider('dataDirname')]
    public function testDirname(string $path, string $expected): void
    {
        $this->assertSame($expected, (new Path($path))->dirname());
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function dataDirname(): array
    {
        return [
            'file' => ['/a/b/file.txt', '/a/b'],
            'trailing slash' => ['/a/b/', '/a'],
            'repeated trailing slashes' => ['/a/b//', '/a'],
            'relative file' => ['file.txt', '.'],
            'file at root' => ['/file', '/'],
            'root' => ['/', '/'],
            'current directory' => ['.', '.'],
            'parent reference is not resolved' => ['/a/b/..', '/a/b'],
            'empty path' => ['', ''],
        ];
    }

    #[DataProvider('dataBasename')]
    public function testBasename(string $path, string $expected): void
    {
        $this->assertSame($expected, (new Path($path))->basename());
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function dataBasename(): array
    {
        return [
            'file' => ['/a/b/file.txt', 'file.txt'],
            'trailing slash' => ['/a/b/', 'b'],
            'repeated trailing slashes' => ['/a/b//', 'b'],
            'relative file' => ['file.txt', 'file.txt'],
            'hidden file' => ['/a/.bashrc', '.bashrc'],
            'no extension' => ['/a/README', 'README'],
            'root' => ['/', ''],
            'current directory' => ['.', '.'],
            'empty path' => ['', ''],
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
            'directory' => ['/a/subdir/', 'subdir'],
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
            'directory' => ['/a/subdir/', ''],
            'hidden file' => ['/a/.bashrc', ''],
            'hidden file, relative' => ['.bashrc', ''],
            'hidden file with extension' => ['/a/.bashrc.bak', 'bak'],
            'current directory' => ['.', ''],
            'parent directory' => ['..', ''],
            'empty path' => ['', ''],
        ];
    }

    #[DataProvider('dataAbsolutePath')]
    public function testAbsolutePath(string $path, bool $exceptionOnError, ?string $expected, bool $expectException): void
    {
        $path = new Path($this->resolve($path), $exceptionOnError);

        if ($expectException) {
            $this->expectException(\RuntimeException::class);
        }

        $this->assertSame(null === $expected ? null : $this->resolve($expected), $path->absolutePath());
    }

    /**
     * @return array<string, array{string, bool, ?string, bool}>
     */
    public static function dataAbsolutePath(): array
    {
        return [
            'resolvable path' => ['{tmp}/../path_test/file.txt', false, '{tmp}/file.txt', false],
            'resolvable path, exception mode' => ['{tmp}/../path_test/file.txt', true, '{tmp}/file.txt', false],
            'symbolic link is resolved' => ['{tmp}/link.txt', false, '{tmp}/file.txt', false],
            'missing path' => ['{tmp}/missing.txt', false, null, false],
            'missing path, exception mode' => ['{tmp}/missing.txt', true, null, true],
            'path with null byte' => ["{tmp}/file\0.txt", false, null, false],
            'path with null byte, exception mode' => ["{tmp}/file\0.txt", true, null, true],
            'empty path' => ['', false, null, false],
            'empty path, exception mode' => ['', true, null, true],
        ];
    }

    #[DataProvider('dataExists')]
    public function testExists(string $path, bool $expected): void
    {
        $this->assertSame($expected, (new Path($this->resolve($path)))->exists());
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function dataExists(): array
    {
        return [
            'file' => ['{tmp}/file.txt', true],
            'directory' => ['{tmp}/subdir', true],
            'symbolic link' => ['{tmp}/link.txt', true],
            'missing path' => ['{tmp}/missing.txt', false],
            'path with null byte' => ["{tmp}/file\0.txt", false],
            'empty path' => ['', false],
        ];
    }

    #[DataProvider('dataIsFile')]
    public function testIsFile(string $path, bool $expected): void
    {
        $this->assertSame($expected, (new Path($this->resolve($path)))->isFile());
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function dataIsFile(): array
    {
        return [
            'file' => ['{tmp}/file.txt', true],
            'symbolic link to a file' => ['{tmp}/link.txt', true],
            'directory' => ['{tmp}/subdir', false],
            'missing path' => ['{tmp}/missing.txt', false],
            'empty path' => ['', false],
        ];
    }

    #[DataProvider('dataIsLink')]
    public function testIsLink(string $path, bool $expected): void
    {
        $this->assertSame($expected, (new Path($this->resolve($path)))->isLink());
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function dataIsLink(): array
    {
        return [
            'symbolic link' => ['{tmp}/link.txt', true],
            'file' => ['{tmp}/file.txt', false],
            'directory' => ['{tmp}/subdir', false],
            'missing path' => ['{tmp}/missing.txt', false],
            'empty path' => ['', false],
        ];
    }

    #[DataProvider('dataIsDir')]
    public function testIsDir(string $path, bool $expected): void
    {
        $this->assertSame($expected, (new Path($this->resolve($path)))->isDir());
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function dataIsDir(): array
    {
        return [
            'directory' => ['{tmp}/subdir', true],
            'directory with trailing slash' => ['{tmp}/subdir/', true],
            'file' => ['{tmp}/file.txt', false],
            'symbolic link to a file' => ['{tmp}/link.txt', false],
            'missing path' => ['{tmp}/missing.txt', false],
            'empty path' => ['', false],
        ];
    }

    #[DataProvider('dataSize')]
    public function testSize(string $path, bool $exceptionOnError, ?int $expected, bool $expectException): void
    {
        $path = new Path($this->resolve($path), $exceptionOnError);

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
            'symbolic link to a file' => ['{tmp}/link.txt', false, 5, false],
            'directory' => ['{tmp}/subdir', false, null, false],
            'directory, exception mode' => ['{tmp}/subdir', true, null, true],
            'missing path' => ['{tmp}/missing.txt', false, null, false],
            'missing path, exception mode' => ['{tmp}/missing.txt', true, null, true],
        ];
    }

    #[DataProvider('dataToString')]
    public function testToString(string $path): void
    {
        $this->assertSame($path, (string) new Path($path));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function dataToString(): array
    {
        return [
            'absolute path' => ['/a/b/file.txt'],
            'relative path' => ['a/../b/./file.txt'],
            'trailing slash' => ['/a/b/'],
            'windows path' => ['C:\\dir\\file.txt'],
            'empty path' => [''],
        ];
    }

    #[DataProvider('dataPermissions')]
    public function testPermissions(string $path, bool $exceptionOnError, bool $expectException): void
    {
        $path = $this->resolve($path);
        $permissions = (new Path($path, $exceptionOnError))->permissions();

        $this->assertInstanceOf(PathPermissions::class, $permissions);

        // The permissions object targets the same path, with the same exception mode.
        if ($expectException) {
            $this->expectException(\RuntimeException::class);
        }

        $this->assertSame(file_exists($path) ? fileperms($path) : null, $permissions->raw());
    }

    /**
     * @return array<string, array{string, bool, bool}>
     */
    public static function dataPermissions(): array
    {
        return [
            'file' => ['{tmp}/file.txt', false, false],
            'file, exception mode' => ['{tmp}/file.txt', true, false],
            'missing path' => ['{tmp}/missing.txt', false, false],
            'missing path, exception mode' => ['{tmp}/missing.txt', true, true],
        ];
    }

    #[DataProvider('dataTimes')]
    public function testTimes(string $path, bool $exceptionOnError, bool $expectException): void
    {
        $path = $this->resolve($path);
        $times = (new Path($path, $exceptionOnError))->times();

        $this->assertInstanceOf(PathTimes::class, $times);

        // The times object targets the same path, with the same exception mode.
        if ($expectException) {
            $this->expectException(\RuntimeException::class);
        }

        $this->assertSame(file_exists($path) ? filemtime($path) : null, $times->modification()?->getTimestamp());
    }

    /**
     * @return array<string, array{string, bool, bool}>
     */
    public static function dataTimes(): array
    {
        return [
            'file' => ['{tmp}/file.txt', false, false],
            'file, exception mode' => ['{tmp}/file.txt', true, false],
            'missing path' => ['{tmp}/missing.txt', false, false],
            'missing path, exception mode' => ['{tmp}/missing.txt', true, true],
        ];
    }
}
