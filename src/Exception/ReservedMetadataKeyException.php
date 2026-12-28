<?php

declare(strict_types=1);

namespace KaririCode\Grpc\Exception;

use KaririCode\Exception\ValidationException;

// ── Exception: ReservedMetadataKeyException ──────────────────────────
// A metadata key the protocol reserves (code 1911).
// ─────────────────────────────────────────────────────────────────────

/**
 * A metadata key that starts with "grpc-", which the protocol reserves, so
 * no value can forge grpc-status or grpc-message.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-008): a kariricode/contract Validation failure, code GRPC_1911
 * (GrpcCode::ReservedMetadataKey). Its private constructor fixes the code;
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
 * use KaririCode\Grpc\Exception\ReservedMetadataKeyException;
 *
 * try {
 *     new Metadata(['grpc-status' => '0']);
 * } catch (ReservedMetadataKeyException $e) {
 *     $refused = $e;
 * }
 * assert(isset($refused));
 * assert($refused->errorCode === GrpcCode::ReservedMetadataKey);
 * ```
 *
 * References: gRPC over HTTP/2 (doc/PROTOCOL-HTTP2.md); ADR-006;
 * KaririCode Specification 4.8.1 §8.4; ADR-003, ADR-008.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class ReservedMetadataKeyException extends ValidationException implements InvalidMessageException
{
    private function __construct(string $message)
    {
        parent::__construct(errorCode: GrpcCode::ReservedMetadataKey, message: $message);
    }

    public static function grpcPrefix(): self
    {
        return new self('Metadata keys that start with "grpc-" are reserved for the protocol.');
    }
}
