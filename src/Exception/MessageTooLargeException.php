<?php

declare(strict_types=1);

namespace KaririCode\Grpc\Exception;

use KaririCode\Exception\ProtocolException;
use KaririCode\Grpc\Enum\StatusCode;

// ── Exception: MessageTooLargeException ──────────────────────────────
// A message above the receive limit (code 1930).
// ─────────────────────────────────────────────────────────────────────

/**
 * A length-prefixed message whose declared length is above the receive
 * limit, checked from the prefix before the bytes arrive. The transport
 * answers RESOURCE_EXHAUSTED.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-008): a kariricode/contract Protocol failure, code GRPC_1930
 * (GrpcCode::MessageTooLarge). Its private constructor fixes the code;
 * each named constructor states one rule. It implements FrameException, so
 * a catch of that name takes it with the other failures of its block.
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
 * use KaririCode\Grpc\Exception\MessageTooLargeException;
 *
 * try {
 *     (new MessageFramer())->parse("\x00\x00\x50\x00\x00");   // a 5 MiB prefix, 4 MiB limit
 * } catch (MessageTooLargeException $e) {
 *     $refused = $e;
 * }
 * assert(isset($refused));
 * assert($refused->status === StatusCode::ResourceExhausted);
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
final class MessageTooLargeException extends ProtocolException implements FrameException
{
    /** The status the transport answers the call with. */
    public private(set) StatusCode $status = StatusCode::ResourceExhausted;

    private function __construct(string $message)
    {
        parent::__construct(errorCode: GrpcCode::MessageTooLarge, message: $message);
    }

    public static function aboveLimit(): self
    {
        return new self('The message is longer than the receive limit.');
    }
}
