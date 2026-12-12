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

        chmod($this->tmpFile, 0644);
    }

    protected function tearDown(): void
    {
        @unlink($this->tmpFile);
        @rmdir($this->tmpDir);
    }

    public function testReadableWritableExecutable(): void
    {
        $perm = new PathPermissions($this->tmpFile);

        $this->assertTrue($perm->isReadable());
        $this->assertTrue($perm->isWritable());
        $this->assertFalse($perm->isExecutable());
    }

    public function testRawPermissions(): void
    {
        $perm = new PathPermissions($this->tmpFile);

        $this->assertEquals(0100644, $perm->raw());
    }

    public function testOctal(): void
    {
        $perm = new PathPermissions($this->tmpFile);

        $this->assertSame('0644', $perm->octal());
    }

    #[DataProvider('dataSymbolic')]
    public function testSymbolic(int $mode, string $expected): void
    {
        chmod($this->tmpFile, $mode);
        clearstatcache();

        $perm = new PathPermissions($this->tmpFile);

        $this->assertSame($expected, $perm->symbolic());
    }

    /**
     * @return array<string, array{int, string}>
     */
    public static function dataSymbolic(): array
    {
        return [
            '0644' => [0o644, 'rw-r--r--'],
            '0755' => [0o755, 'rwxr-xr-x'],
            '0000' => [0o000, '---------'],
            '0777' => [0o777, 'rwxrwxrwx'],
            'setuid with execute' => [0o4755, 'rwsr-xr-x'],
            'setuid without execute' => [0o4644, 'rwSr--r--'],
            'setgid with execute' => [0o2755, 'rwxr-sr-x'],
            'setgid without execute' => [0o2745, 'rwxr-Sr-x'],
            'sticky with execute' => [0o1777, 'rwxrwxrwt'],
            'sticky without execute' => [0o1776, 'rwxrwxrwT'],
            'all special bits' => [0o7777, 'rwsrwsrwt'],
        ];
    }

    public function testOwnerAndGroup(): void
    {
        $perm = new PathPermissions($this->tmpFile);

        $owner = $perm->ownerId();
        $group = $perm->groupId();

        $this->assertIsInt($owner);
        $this->assertIsInt($group);
        // IDs can be 0 (root in Docker/CI, or always on Windows): compare with the real values.
        $this->assertSame(fileowner($this->tmpFile), $owner);
        $this->assertSame(filegroup($this->tmpFile), $group);
    }

    public function testExceptionMode(): void
    {
        $this->expectException(\RuntimeException::class);

        $perm = new PathPermissions('/non/existent/file', true);
        $perm->raw();
    }
}
