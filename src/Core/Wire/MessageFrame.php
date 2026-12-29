<?php

declare(strict_types=1);

namespace KaririCode\Grpc\Core\Wire;

/**
 * One message of a gRPC stream as the framer read it: the bytes and
 * whether the sender compressed them with the call's grpc-encoding.
 *
 * ARFA 1.3: P1 (immutable value). Spec V4.3.3: final readonly.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable; safe to share.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Grpc\Core\Wire\MessageFrame;
 * use KaririCode\Grpc\Core\Wire\MessageFramer;
 *
 * [$frame] = (new MessageFramer())->parse("\x00\x00\x00\x00\x02hi") ?? [null];
 *
 * assert($frame instanceof MessageFrame);
 * assert($frame->message === 'hi' && $frame->length() === 2 && !$frame->compressed);
 * ```
 *
 * References: gRPC over HTTP/2 (Length-Prefixed-Message); ADR-006.
 *
 * @see https://github.com/grpc/grpc/blob/master/doc/PROTOCOL-HTTP2.md#requests
 *
 * @api
 */
final readonly class MessageFrame
{
    public function __construct(
        public string $message,
        public bool $compressed = false,
    ) {}

    public function length(): int
    {
        return strlen($this->message);
    }
}
