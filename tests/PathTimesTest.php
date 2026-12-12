<?php

declare(strict_types=1);

namespace Guillaumetissier\PathUtilities\Tests;

use Guillaumetissier\PathUtilities\PathTimes;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PathTimesTest extends TestCase
{
    private const TIMESTAMP = 1_700_000_000;

    private string $tmpDir;

    private string $tmpFile;

    protected function setUp(): void
    {
        $this->tmpDir = sys_get_temp_dir().'/path_times_test';
        if (!is_dir($this->tmpDir)) {
            mkdir($this->tmpDir);
        }

        $this->tmpFile = $this->tmpDir.'/file.txt';
        file_put_contents($this->tmpFile, 'hello');

        // Fixed access and modification times, so that the expected values are known.
        touch($this->tmpFile, self::TIMESTAMP, self::TIMESTAMP);
        clearstatcache();
    }

    protected function tearDown(): void
    {
        @unlink($this->tmpFile);
        @rmdir($this->tmpDir);
    }

    #[DataProvider('dataAccess')]
    public function testAccess(string $path, bool $exceptionOnError, ?int $expected, bool $expectException): void
    {
        $times = new PathTimes(str_replace('{tmp}', $this->tmpDir, $path), $exceptionOnError);

        if ($expectException) {
            $this->expectException(\RuntimeException::class);
        }

        $this->assertSame($expected, $times->access()?->getTimestamp());
    }

    /**
     * @return array<string, array{string, bool, ?int, bool}>
     */
    public static function dataAccess(): array
    {
        return [
            'file' => ['{tmp}/file.txt', false, self::TIMESTAMP, false],
            'file, exception mode' => ['{tmp}/file.txt', true, self::TIMESTAMP, false],
            'missing path' => ['{tmp}/missing.txt', false, null, false],
            'missing path, exception mode' => ['{tmp}/missing.txt', true, null, true],
        ];
    }

    #[DataProvider('dataModification')]
    public function testModification(string $path, bool $exceptionOnError, ?int $expected, bool $expectException): void
    {
        $times = new PathTimes(str_replace('{tmp}', $this->tmpDir, $path), $exceptionOnError);

        if ($expectException) {
            $this->expectException(\RuntimeException::class);
        }

        $this->assertSame($expected, $times->modification()?->getTimestamp());
    }

    /**
     * @return array<string, array{string, bool, ?int, bool}>
     */
    public static function dataModification(): array
    {
        return [
            'file' => ['{tmp}/file.txt', false, self::TIMESTAMP, false],
            'file, exception mode' => ['{tmp}/file.txt', true, self::TIMESTAMP, false],
            'missing path' => ['{tmp}/missing.txt', false, null, false],
            'missing path, exception mode' => ['{tmp}/missing.txt', true, null, true],
        ];
    }

    // The inode change time cannot be set: it is compared with the value from filectime().
    #[DataProvider('dataInodeChange')]
    public function testInodeChange(string $path, bool $exceptionOnError, bool $expectException): void
    {
        $path = str_replace('{tmp}', $this->tmpDir, $path);
        $times = new PathTimes($path, $exceptionOnError);

        if ($expectException) {
            $this->expectException(\RuntimeException::class);
        }

        $this->assertSame(file_exists($path) ? filectime($path) : null, $times->inodeChange()?->getTimestamp());
    }

    /**
     * @return array<string, array{string, bool, bool}>
     */
    public static function dataInodeChange(): array
    {
        return [
            'file' => ['{tmp}/file.txt', false, false],
            'file, exception mode' => ['{tmp}/file.txt', true, false],
            'missing path' => ['{tmp}/missing.txt', false, false],
            'missing path, exception mode' => ['{tmp}/missing.txt', true, true],
        ];
    }
}
