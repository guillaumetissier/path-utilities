<?php

declare(strict_types=1);

namespace Guillaumetissier\PathUtilities\Internal;

/**
 * @internal
 */
trait FilesystemErrorHandlingTrait
{
    protected bool $exceptionOnError = false;

    /**
     * Executes a filesystem call and optionally converts PHP warnings into exceptions.
     *
     * When exception mode is disabled, returns null on failure.
     * When enabled, PHP warnings are converted into RuntimeException, and a
     * failure reported only by a `false` return value (e.g. realpath() on a
     * missing path, which emits no warning) throws a RuntimeException too.
     *
     * A ValueError raised for an invalid argument (e.g. realpath() on a path
     * containing a null byte) is treated as a failure as well: null when
     * exception mode is disabled, RuntimeException when it is enabled.
     *
     * @template T
     *
     * @param callable(): (T|false) $callback
     *
     * @return T|null
     *
     * @throws \RuntimeException When exception mode is enabled and the call fails
     */
    private function callWithException(callable $callback): mixed
    {
        if (!$this->exceptionOnError) {
            try {
                $ret = @$callback();
            } catch (\ValueError) {
                return null;
            }

            return false === $ret ? null : $ret;
        }

        set_error_handler(
            function ($severity, $message) {
                throw new \RuntimeException($message);
            },
            E_WARNING
        );

        try {
            $ret = $callback();
        } catch (\ValueError $e) {
            throw new \RuntimeException($e->getMessage(), 0, $e);
        } finally {
            restore_error_handler();
        }

        if (false === $ret) {
            throw new \RuntimeException('Filesystem operation failed.');
        }

        return $ret;
    }
}
