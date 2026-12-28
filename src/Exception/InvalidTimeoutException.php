<?php

declare(strict_types=1);

namespace KaririCode\Grpc\Exception;

use KaririCode\Exception\ValidationException;

// ── Exception: InvalidTimeoutException ───────────────────────────────
// A grpc-timeout of the wrong form (code 1917).
// ─────────────────────────────────────────────────────────────────────

/**
 * A grpc-timeout header that is not one to eight digits and a unit. The
 * value is not repeated (E-047).
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-008): a kariricode/contract Validation failure, code GRPC_1917
 * (GrpcCode::InvalidTimeout). Its private constructor fixes the code; each
 * named constructor states one rule. It implements
 * InvalidMessageException, so a catch of that name takes it with the other
 * failures of its block.
 *
 * Preconditions: built only by its named constructors; a message states
 * the rule and never repeats a value a client supplied (E-047).
 *
 * Thread-safety: an exception, created per failure.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Grpc\Core\Wire\Timeout;
 * use KaririCode\Grpc\Exception\GrpcCode;
 * use KaririCode\Grpc\Exception\InvalidTimeoutException;
 *
 * try {
 *     Timeout::seconds('5 seconds');
 * } catch (InvalidTimeoutException $e) {
 *     $refused = $e;
 * }
 * assert(isset($refused));
 * assert($refused->errorCode === GrpcCode::InvalidTimeout);
 * ```
 *
 * References: gRPC over HTTP/2 (doc/PROTOCOL-HTTP2.md) (Timeout); ADR-006;
 * KaririCode Specification 4.8.1 §8.4; ADR-003, ADR-008.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class InvalidTimeoutException extends ValidationException implements InvalidMessageException
{
    private function __construct(string $message)
    {
        parent::__construct(errorCode: GrpcCode::InvalidTimeout, message: $message);
    }

    public static function malformed(): self
    {
        return new self('A grpc-timeout is one to eight digits and a unit: H, M, S, m, u or n.');
    }
}
