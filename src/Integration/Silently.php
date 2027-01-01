<?php

declare(strict_types=1);

namespace KaririCode\Grpc\Integration;

/**
 * Runs an OpenSSL call with PHP's warnings silenced, so the caller acts on
 * the call's return value (false for a PEM it cannot read) instead of
 * leaving a warning in the log; the `@` operator is not used (Spec V4.3.3
 * §29.2).
 *
 * ARFA 1.3: P2 (wraps one I/O step). Spec V4.3.3: stateless, final.
 *
 * Preconditions: the closure reports failure through its return value.
 *
 * Thread-safety: installs a handler for the duration of the call and
 * restores the previous one, even when the closure throws.
 *
 * Side effects: those of the closure.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Grpc\Integration\Silently;
 *
 * $certificate = Silently::run(
 *     static fn (): OpenSSLCertificate|false => openssl_x509_read('not a PEM'),
 * );
 *
 * assert($certificate === false);   // no warning: the caller acts on the return value
 * ```
 *
 * References: PHP manual, set_error_handler(); KaririCode Spec V4.3.3
 * §29.2.
 *
 * @see https://www.php.net/manual/en/function.set-error-handler.php
 *
 * @internal a helper of this package, no part of its API since 7.0.0
 */
final class Silently
{
    /**
     * @template T
     *
     * @param \Closure(): T $operation
     *
     * @return T
     */
    public static function run(\Closure $operation): mixed
    {
        set_error_handler(static fn(): bool => true);

        try {
            return $operation();
        } finally {
            restore_error_handler();
        }
    }
}
