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

    /**
     * Returns the path with '.', '..' and repeated or trailing separators resolved,
     * without accessing the filesystem: the path does not need to exist, and
     * symbolic links are not followed (unlike absolutePath()).
     *
     * Like dirname() and basename(), it follows the rules of the host operating
     * system. On Linux or macOS, only '/' is a separator. On Windows, '/' and '\'
     * are separators, drive letters ('C:') and UNC paths ('\\server\share') are
     * kept as a prefix, and the result uses '\'.
     *
     * '..' cannot go above the root of an absolute path ('/..' gives '/'), and is
     * kept at the start of a relative one ('a/../../b' gives '../b'). A relative
     * path that resolves to nothing gives '.', and an empty path stays empty.
     *
     * Examples on Linux: '/a/./b/../c//d' gives '/a/c/d', 'a/b/' gives 'a/b'.
     */
    public function normalize(): self
    {
        return new self(self::normalizePath($this->path, self::isWindows()), $this->exceptionOnError);
    }

    /**
     * Tells whether the path is absolute, i.e. does not depend on the current
     * working directory (or on the current drive on Windows). The path is only
     * parsed, following the rules of the host operating system.
     *
     * On Linux or macOS, a path is absolute when it starts with '/'. On Windows,
     * it is absolute when it starts with a drive letter followed by a separator
     * ('C:\a', 'C:/a') or is a UNC path ('\\server\share'); '\a' (root of the
     * current drive) and 'C:a' (relative to the current directory of drive C:)
     * are not.
     */
    public function isAbsolute(): bool
    {
        return self::isAbsolutePath($this->path, self::isWindows());
    }

    /**
     * Tells whether the path is relative: the opposite of isAbsolute().
     * An empty path is relative.
     */
    public function isRelative(): bool
    {
        return !$this->isAbsolute();
    }

    /**
     * Returns the path relative to a base path, without accessing the filesystem:
     * '/a/b/c' relative to '/a/d' gives '../b/c'. A path relative to itself gives '.'.
     *
     * Both paths are normalized first (see normalize()) and are treated as
     * directories for the base. Symbolic links are not resolved. On Windows,
     * the comparison ignores case and the result uses '\'.
     *
     * @param self|string $base The path to start from
     *
     * @throws \InvalidArgumentException When no relative path leads from the base to the path: one is
     *                                   absolute and the other relative, they are on different drives
     *                                   or UNC shares, or the base goes further up ('..') than the path
     */
    public function relativeTo(self|string $base): self
    {
        return new self(self::relativePath($this->path, (string) $base, self::isWindows()), $this->exceptionOnError);
    }

    /**
     * Appends segments to the path, with a single separator between them,
     * without accessing the filesystem: Path::of('/a/')->join('b', '/c.txt')
     * gives '/a/b/c.txt'.
     *
     * Every segment is appended, even an absolute one, and empty segments are
     * ignored. '.' and '..' are kept: call normalize() to resolve them. On
     * Windows, the separator added is '\', and a drive alone stays drive-relative
     * (Path::of('C:')->join('a') gives 'C:a').
     */
    public function join(self|string ...$segments): self
    {
        return new self(
            self::joinPaths($this->path, array_values(array_map('strval', $segments)), self::isWindows()),
            $this->exceptionOnError
        );
    }

    /**
     * Returns the path with its extension replaced, added, or removed when $extension
     * is '': Path::of('/a/report.txt')->withExtension('md') gives '/a/report.md'.
     *
     * A leading dot in $extension is ignored ('.md' and 'md' are the same). Only the
     * last extension is replaced ('archive.tar.gz' with 'bz2' gives 'archive.tar.bz2'),
     * and a hidden file has no extension to replace ('.bashrc' with 'bak' gives
     * '.bashrc.bak'). Trailing separators are removed.
     *
     * @throws \InvalidArgumentException When the path has no file name ('', '/', '.' or '..')
     *                                   or the extension contains a separator
     */
    public function withExtension(string $extension): self
    {
        return new self(self::replaceExtension($this->path, $extension, self::isWindows()), $this->exceptionOnError);
    }

    private static function isWindows(): bool
    {
        return '\\' === DIRECTORY_SEPARATOR;
    }

    /**
     * @param list<string> $segments
     */
    private static function joinPaths(string $path, array $segments, bool $windows): string
    {
        $separators = $windows ? '/\\' : '/';

        foreach ($segments as $segment) {
            if ('' === $segment) {
                continue;
            }

            if ('' === $path) {
                $path = $segment;
            } elseif ($windows && 1 === preg_match('/^[A-Za-z]:$/', $path)) {
                // 'C:' followed by 'a' is 'C:a', relative to the current directory of drive C:.
                $path .= ltrim($segment, $separators);
            } elseif (str_contains($separators, substr($path, -1))) {
                $path .= ltrim($segment, $separators);
            } else {
                $path .= ($windows ? '\\' : '/').ltrim($segment, $separators);
            }
        }

        return $path;
    }

    private static function replaceExtension(string $path, string $extension, bool $windows): string
    {
        $separators = $windows ? '/\\' : '/';

        if (str_starts_with($extension, '.')) {
            $extension = substr($extension, 1);
        }

        if ('' !== $extension && false !== strpbrk($extension, $separators)) {
            throw new \InvalidArgumentException(sprintf('The extension "%s" contains a separator.', $extension));
        }

        $path = rtrim($path, $separators);
        $lastSeparator = -1;
        foreach (str_split($separators) as $separator) {
            $position = strrpos($path, $separator);
            if (false !== $position && $position > $lastSeparator) {
                $lastSeparator = $position;
            }
        }
        $basename = substr($path, $lastSeparator + 1);

        if ($windows && -1 === $lastSeparator && 1 === preg_match('/^[A-Za-z]:/', $basename)) {
            // 'C:report.txt': the file name follows the drive letter.
            $basename = substr($basename, 2);
        }

        if (in_array($basename, ['', '.', '..'], true)) {
            throw new \InvalidArgumentException(sprintf('The path "%s" has no file name to give an extension to.', $path));
        }

        // As in extension(), a leading dot does not start an extension.
        $dot = strrpos($basename, '.');
        if (false !== $dot && '' !== ltrim(substr($basename, 0, $dot), '.')) {
            $path = substr($path, 0, strlen($path) - strlen($basename) + $dot);
        }

        return '' === $extension ? $path : $path.'.'.$extension;
    }

    private static function isAbsolutePath(string $path, bool $windows): bool
    {
        ['prefix' => $prefix, 'absolute' => $absolute] = self::splitPath($path, $windows);

        if (!$windows) {
            return $absolute;
        }

        // A UNC prefix is always absolute; a drive letter is only absolute when followed by a separator.
        return str_starts_with($prefix, '\\\\') || ('' !== $prefix && $absolute);
    }

    private static function relativePath(string $path, string $base, bool $windows): string
    {
        $target = self::splitPath($path, $windows);
        $from = self::splitPath($base, $windows);

        $equals = $windows
            ? static fn (string $a, string $b): bool => 0 === strcasecmp($a, $b)
            : static fn (string $a, string $b): bool => $a === $b;

        if ($target['absolute'] !== $from['absolute'] || !$equals($target['prefix'], $from['prefix'])) {
            throw new \InvalidArgumentException(sprintf('No relative path leads from "%s" to "%s".', $base, $path));
        }

        $common = 0;
        $max = min(count($target['segments']), count($from['segments']));
        while ($common < $max && $equals($target['segments'][$common], $from['segments'][$common])) {
            ++$common;
        }

        $up = array_slice($from['segments'], $common);
        if (in_array('..', $up, true)) {
            // The base goes up into directories whose names are unknown here.
            throw new \InvalidArgumentException(sprintf('No relative path leads from "%s" to "%s".', $base, $path));
        }

        $segments = [...array_fill(0, count($up), '..'), ...array_slice($target['segments'], $common)];

        return [] === $segments ? '.' : implode($windows ? '\\' : '/', $segments);
    }

    private static function normalizePath(string $path, bool $windows): string
    {
        if ('' === $path) {
            return '';
        }

        ['prefix' => $prefix, 'absolute' => $absolute, 'segments' => $segments] = self::splitPath($path, $windows);

        $separator = $windows ? '\\' : '/';
        $body = implode($separator, $segments);

        if ($absolute) {
            // A UNC root has no trailing separator; '/' and 'C:\' keep theirs.
            return str_starts_with($prefix, '\\\\') && '' === $body ? $prefix : $prefix.$separator.$body;
        }

        return $prefix.('' === $body && '' === $prefix ? '.' : $body);
    }

    /**
     * Splits a path into its prefix (drive letter or UNC root, Windows only), whether
     * it starts at a root, and its segments with '.' and '..' resolved.
     *
     * @return array{prefix: string, absolute: bool, segments: list<string>}
     */
    private static function splitPath(string $path, bool $windows): array
    {
        $separator = $windows ? '\\' : '/';
        $prefix = '';

        if ($windows) {
            $path = str_replace('/', '\\', $path);

            if (1 === preg_match('/^\\\\\\\\[^\\\\]+\\\\[^\\\\]+/', $path, $matches)) {
                // UNC path: '\\server\share' is the root.
                $prefix = $matches[0];
                $path = '\\'.substr($path, strlen($prefix));
            } elseif (1 === preg_match('/^[A-Za-z]:/', $path)) {
                // Drive letter, followed by an absolute ('C:\a') or a drive-relative ('C:a') path.
                $prefix = substr($path, 0, 2);
                $path = substr($path, 2);
            }
        }

        $absolute = str_starts_with($path, $separator);
        $segments = [];

        foreach (explode($separator, $path) as $segment) {
            if ('' === $segment || '.' === $segment) {
                continue;
            }

            if ('..' !== $segment) {
                $segments[] = $segment;
            } elseif ([] !== $segments && '..' !== end($segments)) {
                array_pop($segments);
            } elseif (!$absolute) {
                $segments[] = '..';
            }
        }

        return ['prefix' => $prefix, 'absolute' => $absolute, 'segments' => $segments];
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
