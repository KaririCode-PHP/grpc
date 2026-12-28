<?php

declare(strict_types=1);

namespace KaririCode\Grpc\Core\Message;

use KaririCode\Grpc\Enum\StatusCode;

/**
 * The answer to a call: the serialized response message, the status, and
 * the metadata sent as response headers and as trailers. A failed call
 * normally carries no message; the transport then sends a trailers-only
 * response with grpc-status and grpc-message.
 *
 * ARFA 1.3: P1 (immutable; with*() returns a new instance). Spec V4.3.3:
 * final readonly.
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
 * use KaririCode\Grpc\Core\Message\GrpcResponse;
 * use KaririCode\Grpc\Core\Message\Status;
 *
 * $ok = GrpcResponse::ok('{"total":42}');
 * $failed = GrpcResponse::error(Status::invalidArgument('quantity must be positive'));
 *
 * assert($ok->isOk() && !$failed->isOk());
 * assert($failed->message === '' && $failed->status->message === 'quantity must be positive');
 * ```
 *
 * References: gRPC over HTTP/2 (Responses, Trailers-Only); ADR-002.
 *
 * @see https://github.com/grpc/grpc/blob/master/doc/PROTOCOL-HTTP2.md#responses
 *
 * @api
 */
final readonly class GrpcResponse
{
    public function __construct(
        public string $message = '',
        public Status $status = new Status(StatusCode::Ok),
        public Metadata $headers = new Metadata(),
        public Metadata $trailers = new Metadata(),
    ) {}

    public static function ok(string $message = '', Metadata $headers = new Metadata()): self
    {
        return new self(message: $message, status: Status::ok(), headers: $headers);
    }

    public static function error(Status $status, Metadata $trailers = new Metadata()): self
    {
        return new self(message: '', status: $status, trailers: $trailers);
    }

    public function isOk(): bool
    {
        return $this->status->isOk();
    }

    public function withMessage(string $message): self
    {
        return new self(message: $message, status: $this->status, headers: $this->headers, trailers: $this->trailers);
    }

    public function withStatus(Status $status): self
    {
        return new self(message: $this->message, status: $status, headers: $this->headers, trailers: $this->trailers);
    }

    public function withHeaders(Metadata $headers): self
    {
        return new self(message: $this->message, status: $this->status, headers: $headers, trailers: $this->trailers);
    }

    public function withTrailers(Metadata $trailers): self
    {
        return new self(message: $this->message, status: $this->status, headers: $this->headers, trailers: $trailers);
    }
}
