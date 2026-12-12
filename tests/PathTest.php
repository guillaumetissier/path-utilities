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
    public function testAbsolutePath(string $relativePath, bool $exceptionOnError, ?string $expected, bool $expectException): void
    {
        $path = new Path($this->tmpDir.$relativePath, $exceptionOnError);

        if ($expectException) {
            $this->expectException(\RuntimeException::class);
        }

        $abs = $path->absolutePath();
        $this->assertSame(null === $expected ? null : $this->tmpDir.$expected, $abs);
    }

    public static function dataAbsolutePath(): array
    {
        return [
            'resolvable path' => ['/../path_test/file.txt', false, '/file.txt', false],
            'resolvable path, exception mode' => ['/../path_test/file.txt', true, '/file.txt', false],
            'missing path' => ['/missing.txt', false, null, false],
            'missing path, exception mode' => ['/missing.txt', true, null, true],
            'path with null byte' => ["/file\0.txt", false, null, false],
            'path with null byte, exception mode' => ["/file\0.txt", true, null, true],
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
