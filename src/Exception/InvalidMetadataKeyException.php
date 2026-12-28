<?php

declare(strict_types=1);

namespace KaririCode\Grpc\Exception;

use KaririCode\Exception\ValidationException;

// ── Exception: InvalidMetadataKeyException ───────────────────────────
// A metadata key of the wrong form (code 1910).
// ─────────────────────────────────────────────────────────────────────

/**
 * A metadata key outside 0-9, a-z, "_", "-" and ".", so it could not
 * travel as an HTTP/2 header name. The key is not repeated (E-047).
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-008): a kariricode/contract Validation failure, code GRPC_1910
 * (GrpcCode::InvalidMetadataKey). Its private constructor fixes the code;
 * each named constructor states one rule. It implements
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
 * use KaririCode\Grpc\Core\Message\Metadata;
 * use KaririCode\Grpc\Exception\GrpcCode;
 * use KaririCode\Grpc\Exception\InvalidMetadataKeyException;
 *
 * try {
 *     new Metadata(['x api key' => 'k-123']);   // a space in the key
 * } catch (InvalidMetadataKeyException $e) {
 *     $refused = $e;
 * }
 * assert(isset($refused));
 * assert($refused->errorCode === GrpcCode::InvalidMetadataKey);
 * ```
 *
 * References: gRPC over HTTP/2 (doc/PROTOCOL-HTTP2.md); ADR-006;
 * KaririCode Specification 4.8.1 §8.4; ADR-003, ADR-008.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class InvalidMetadataKeyException extends ValidationException implements InvalidMessageException
{
    private function __construct(string $message)
    {
        parent::__construct(errorCode: GrpcCode::InvalidMetadataKey, message: $message);
    }

    public static function malformed(): self
    {
        return new self('A metadata key is one or more of 0-9, a-z, "_", "-" and ".".');
    }
}
