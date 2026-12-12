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
     * @throws \RuntimeException When exception mode is enabled and the call fails
     */
    private function callWithException(callable $callback): mixed
    {
        if (!$this->exceptionOnError) {
            return false === ($ret = @$callback()) ? null : $ret;
        }

        set_error_handler(
            function ($severity, $message) {
                throw new \RuntimeException($message);
            },
            E_WARNING
        );

        try {
            $ret = $callback();
        } finally {
            restore_error_handler();
        }

        if (false === $ret) {
            throw new \RuntimeException('Filesystem operation failed.');
        }

        return $ret;
    }
}
