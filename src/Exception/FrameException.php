<?php

declare(strict_types=1);

namespace KaririCode\Grpc\Exception;

use KaririCode\Grpc\Enum\StatusCode;

// ── Exception: FrameException ────────────────────────────────────────
// A length-prefixed message that breaks the framing (codes 1930, 1931).
// ─────────────────────────────────────────────────────────────────────

/**
 * A length-prefixed message breaks the framing of gRPC over HTTP/2: its
 * declared length is above the receive limit, or its compressed-flag byte
 * is neither 0 nor 1. Each carries the status the transport answers with
 * in $status.
 *
 * Implemented by the final failures InvalidCompressedFlagException
 * (GRPC_1931), MessageTooLargeException (GRPC_1930). Since 6.0.0 it is an
 * interface: each failure is its own final class (ADR-008), and a catch of
 * this name keeps working.
 *
 * Preconditions: implemented only by the final exceptions of this
 * namespace.
 *
 * Thread-safety: an interface.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Grpc\Core\Message\GrpcResponse;
 * use KaririCode\Grpc\Core\Message\Status;
 * use KaririCode\Grpc\Core\Wire\MessageFramer;
 * use KaririCode\Grpc\Enum\StatusCode;
 * use KaririCode\Grpc\Exception\FrameException;
 *
 * try {
 *     (new MessageFramer(maxMessageSize: 16))->parse("\x00\x00\x00\x01\x00");   // announces 256 bytes
 * } catch (FrameException $e) {
 *     $response = GrpcResponse::error(new Status($e->status, 'Message rejected'));
 * }
 * assert(isset($response) && $response->status->code === StatusCode::ResourceExhausted);
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4; ADR-003, ADR-008.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
interface FrameException extends GrpcException
{
    /** The status the transport answers the call with. */
    public StatusCode $status { get; }
}
