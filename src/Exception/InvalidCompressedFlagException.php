<?php

declare(strict_types=1);

namespace KaririCode\Grpc\Exception;

use KaririCode\Exception\ProtocolException;
use KaririCode\Grpc\Enum\StatusCode;

// ── Exception: InvalidCompressedFlagException ────────────────────────
// A compressed flag other than 0 or 1 (code 1931).
// ─────────────────────────────────────────────────────────────────────

/**
 * A length-prefixed message whose compressed-flag byte is neither 0 nor 1.
 * The transport answers INTERNAL.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-008): a kariricode/contract Protocol failure, code GRPC_1931
 * (GrpcCode::InvalidCompressedFlag). Its private constructor fixes the
 * code; each named constructor states one rule. It implements
 * FrameException, so a catch of that name takes it with the other failures
 * of its block.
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
 * use KaririCode\Grpc\Core\Wire\MessageFramer;
 * use KaririCode\Grpc\Enum\StatusCode;
 * use KaririCode\Grpc\Exception\InvalidCompressedFlagException;
 *
 * try {
 *     (new MessageFramer())->parse("\x02\x00\x00\x00\x00");
 * } catch (InvalidCompressedFlagException $e) {
 *     $refused = $e;
 * }
 * assert(isset($refused));
 * assert($refused->status === StatusCode::Internal);
 * ```
 *
 * References: gRPC over HTTP/2 (doc/PROTOCOL-HTTP2.md)
 * (Length-Prefixed-Message); ADR-006; KaririCode Specification 4.8.1 §8.4;
 * ADR-003, ADR-008.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class InvalidCompressedFlagException extends ProtocolException implements FrameException
{
    /** The status the transport answers the call with. */
    public private(set) StatusCode $status = StatusCode::Internal;

    private function __construct(string $message)
    {
        parent::__construct(errorCode: GrpcCode::InvalidCompressedFlag, message: $message);
    }

    public static function notZeroOrOne(): self
    {
        return new self('The compressed flag of a message is 0 or 1.');
    }
}
