<?php

declare(strict_types=1);

namespace Guillaumetissier\PathUtilities;

use Guillaumetissier\PathUtilities\Internal\FilesystemErrorHandlingTrait;

final class PathPermissions
{
    use FilesystemErrorHandlingTrait;

    public function __construct(private readonly string $path, bool $exceptionOnError = false)
    {
        $this->exceptionOnError = $exceptionOnError;
    }

    public function isReadable(): bool
    {
        return is_readable($this->path);
    }

    public function isWritable(): bool
    {
        return is_writable($this->path);
    }

    public function isExecutable(): bool
    {
        return is_executable($this->path);
    }

    /**
     * Returns file permissions.
     *
     * Returns null if the path does not exist or permissions cannot be read.
     *
     * @return int|null File permissions as an integer or null on failure
     */
    public function raw(): ?int
    {
        return $this->callWithException(fn () => fileperms($this->path));
    }

    /**
     * Returns permissions in octal form (e.g. 0755).
     */
    public function octal(): ?string
    {
        if (null === ($perms = $this->raw())) {
            return null;
        }

        return substr(sprintf('%o', $perms), -4);
    }

    /**
     * Returns symbolic permissions (e.g. rwxr-xr--), as shown by `ls -l`.
     *
     * The setuid, setgid and sticky bits replace the matching execute
     * character: 's' or 't' when execute is also set, 'S' or 'T' otherwise
     * (e.g. 4755 gives rwsr-xr-x, 1777 gives rwxrwxrwt).
     */
    public function symbolic(): ?string
    {
        if (null === ($perms = $this->raw())) {
            return null;
        }

        // [read bit, write bit, execute bit, special bit, special char] for owner, group, others.
        $classes = [
            [0o400, 0o200, 0o100, 0o4000, 's'],
            [0o040, 0o020, 0o010, 0o2000, 's'],
            [0o004, 0o002, 0o001, 0o1000, 't'],
        ];

        $result = '';
        foreach ($classes as [$read, $write, $execute, $special, $specialChar]) {
            $result .= ($perms & $read) ? 'r' : '-';
            $result .= ($perms & $write) ? 'w' : '-';

            if ($perms & $special) {
                $result .= ($perms & $execute) ? $specialChar : strtoupper($specialChar);
            } else {
                $result .= ($perms & $execute) ? 'x' : '-';
            }
        }

        return $result;
    }

    /**
     * Returns the group ID of the file.
     *
     * Returns null if the path does not exist or the group cannot be determined.
     *
     * @return int|null Group ID or null on failure
     */
    public function groupId(): ?int
    {
        return $this->callWithException(fn () => filegroup($this->path));
    }

    /**
     * Returns the owner ID of the file.
     *
     * Returns null if the path does not exist or the owner cannot be determined.
     *
     * @return int|null Owner ID or null on failure
     */
    public function ownerId(): ?int
    {
        return $this->callWithException(fn () => fileowner($this->path));
    }
}
