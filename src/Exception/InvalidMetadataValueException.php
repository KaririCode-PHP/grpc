<?php

declare(strict_types=1);

namespace KaririCode\Grpc\Exception;

use KaririCode\Exception\ValidationException;

// ── Exception: InvalidMetadataValueException ─────────────────────────
// An ASCII metadata value with a control character (code 1912).
// ─────────────────────────────────────────────────────────────────────

/**
 * An ASCII metadata value with a character outside space and printable
 * ASCII, which could split the headers. Binary values use a key ending in
 * "-bin". The value is not repeated (E-047).
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-008): a kariricode/contract Validation failure, code GRPC_1912
 * (GrpcCode::InvalidMetadataValue). Its private constructor fixes the
 * code; each named constructor states one rule. It implements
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
 * use KaririCode\Grpc\Exception\InvalidMetadataValueException;
 *
 * try {
 *     new Metadata(['trace' => "a\r\nb"]);
 * } catch (InvalidMetadataValueException $e) {
 *     $refused = $e;
 * }
 * assert(isset($refused));
 * assert($refused->errorCode === GrpcCode::InvalidMetadataValue);
 * assert((new Metadata(['trace-bin' => "a\r\nb"]))->has('trace-bin'));
 * ```
 *
 * References: gRPC over HTTP/2 (doc/PROTOCOL-HTTP2.md); ADR-006;
 * KaririCode Specification 4.8.1 §8.4; ADR-003, ADR-008.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class InvalidMetadataValueException extends ValidationException implements InvalidMessageException
{
    private function __construct(string $message)
    {
        parent::__construct(errorCode: GrpcCode::InvalidMetadataValue, message: $message);
    }

    public static function notPrintableAscii(): self
    {
        return new self('An ASCII metadata value holds space and printable ASCII only; binary values use a key ending in "-bin".');
    }
}
