<?php

declare(strict_types=1);

namespace Guillaumetissier\PathUtilities;

use Guillaumetissier\PathUtilities\Internal\FilesystemErrorHandlingTrait;

/**
 * Value object representing a filesystem path.
 *
 * This class provides read-only helpers around filesystem paths
 * (existence, permissions, metadata).
 *
 * By default, filesystem errors are silenced and methods return `null`
 * on failure. When exception mode is enabled, filesystem warnings are
 * converted to RuntimeException.
 *
 * dirname(), basename(), filename(), extension() and parent() only parse the
 * path string, with PHP's dirname() and pathinfo(), and follow the rules of
 * the host operating system: '\' is a separator (and drive letters and UNC
 * paths are recognised) on Windows only. On Linux or macOS, 'C:\dir\file.txt'
 * has the dirname '.' and is its own basename.
 */
final class Path
{
    use FilesystemErrorHandlingTrait;

    public function __construct(private readonly string $path, bool $exceptionOnError = false)
    {
        $this->exceptionOnError = $exceptionOnError;
    }

    /**
     * Creates a path from a string: same as `new Path($path, $exceptionOnError)`.
     */
    public static function of(string $path, bool $exceptionOnError = false): self
    {
        return new self($path, $exceptionOnError);
    }

    /**
     * Creates a path for the current working directory.
     *
     * Unlike the other methods, this one throws whatever the exception mode,
     * as it has no path to return when the directory cannot be determined.
     *
     * @throws \RuntimeException When the current working directory cannot be determined
     *                           (e.g. it has been deleted)
     */
    public static function cwd(bool $exceptionOnError = false): self
    {
        $cwd = getcwd();

        if (false === $cwd) {
            throw new \RuntimeException('The current working directory cannot be determined.');
        }

        return new self($cwd, $exceptionOnError);
    }

    /**
     * Creates a path for the system temporary directory, as given by sys_get_temp_dir().
     */
    public static function tempDir(bool $exceptionOnError = false): self
    {
        return new self(sys_get_temp_dir(), $exceptionOnError);
    }

    public function withExceptionOnError(bool $exceptionOnError = true): self
    {
        return new self($this->path, $exceptionOnError);
    }

    public function parent(): self
    {
        return new self(dirname($this->path), $this->exceptionOnError);
    }

    public function dirname(): string
    {
        return pathinfo($this->path, PATHINFO_DIRNAME);
    }

    public function basename(): string
    {
        return pathinfo($this->path, PATHINFO_BASENAME);
    }

    /**
     * Returns the basename without its extension.
     *
     * A leading dot does not start an extension: '.bashrc' gives '.bashrc',
     * '.bashrc.bak' gives '.bashrc', and '.' or '..' are returned unchanged.
     */
    public function filename(): string
    {
        return $this->hasExtension() ? pathinfo($this->path, PATHINFO_FILENAME) : $this->basename();
    }

    /**
     * Returns the extension, or '' when there is none.
     *
     * By default the extension is lowercased ('File.TXT' gives 'txt'), unlike
     * basename() and filename(); pass false to keep its original case ('TXT').
     *
     * A leading dot does not start an extension: '.bashrc', '.' and '..' have none.
     *
     * @param bool $lowercase Whether to lowercase the extension
     */
    public function extension(bool $lowercase = true): string
    {
        if (!$this->hasExtension()) {
            return '';
        }

        $extension = pathinfo($this->path, PATHINFO_EXTENSION);

        return $lowercase ? strtolower($extension) : $extension;
    }

    /**
     * Tells whether the basename has an extension, i.e. a dot that is not
     * its first character. pathinfo() alone treats the leading dot of a
     * hidden file ('.bashrc') as the start of an extension.
     */
    private function hasExtension(): bool
    {
        return str_contains(ltrim($this->basename(), '.'), '.');
    }

    /**
     * Returns the absolute canonical path.
     *
     * Returns null if the path is empty, does not exist or cannot be resolved,
     * or throws a RuntimeException in that case when exception mode is enabled.
     * An empty path is not resolved to the current working directory.
     *
     * @return string|null Absolute path or null on failure
     *
     * @throws \RuntimeException When exception mode is enabled and the path cannot be resolved
     */
    public function absolutePath(): ?string
    {
        // realpath('') returns the current working directory: treat it as a failure.
        return $this->callWithException(fn () => '' === $this->path ? false : realpath($this->path));
    }

    public function exists(): bool
    {
        return file_exists($this->path);
    }

    public function isFile(): bool
    {
        return is_file($this->path);
    }

    public function isLink(): bool
    {
        return is_link($this->path);
    }

    public function isDir(): bool
    {
        return is_dir($this->path);
    }

    /**
     * Returns the file size in bytes.
     *
     * Returns null if the path does not exist, is not a file,
     * or the size cannot be determined, or throws a RuntimeException in
     * that case when exception mode is enabled.
     *
     * @return int|null File size in bytes or null on failure
     *
     * @throws \RuntimeException When exception mode is enabled and the size cannot be determined
     */
    public function size(): ?int
    {
        // filesize() also succeeds on directories (e.g. 4096): only regular files have a size here.
        // A missing path still goes through filesize(), so its warning reaches exception mode.
        return $this->callWithException(
            fn () => file_exists($this->path) && !is_file($this->path) ? false : filesize($this->path)
        );
    }

    public function __toString(): string
    {
        return $this->path;
    }

    public function permissions(): PathPermissions
    {
        return new PathPermissions($this->path, $this->exceptionOnError);
    }

    public function times(): PathTimes
    {
        return new PathTimes($this->path, $this->exceptionOnError);
    }
}
