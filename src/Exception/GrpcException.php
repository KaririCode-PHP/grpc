<?php

declare(strict_types=1);

namespace KaririCode\Grpc\Exception;

use KaririCode\Exception\ErrorCode;
use Throwable;

// ── Exception: GrpcException ─────────────────────────────────────────
// Every failure of kariricode/grpc (codes 1900–1999).
// ─────────────────────────────────────────────────────────────────────

/**
 * Marks every exception kariricode/grpc throws, so a caller can catch the
 * package's failures in one clause and read their code: a call ended with
 * a status, a value that breaks a rule of gRPC or of the JSON codec, a
 * message that breaks the framing, the server wired wrong, the router
 * normalizer given another request.
 *
 * Preconditions: implemented only by this package's exceptions; each
 * carries a GrpcCode.
 *
 * Thread-safety: an exception belongs to the call that threw it.
 *
 * Side effects: none.
 *
 * Example:
 *
 *     try {
 *         $response = $handler->handle(GrpcRequest::fromPath($path, $body, $metadata));
 *     } catch (GrpcException $e) {
 *         $logger->warning($e->getMessage(), ['code' => $e->errorCode->value]);   // "[GRPC_1915] A gRPC :path is ..."
 *     }
 *
 * References: KaririCode Specification 4.8.1 §8.4; ADR-003, ADR-008.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @since 6.0.0
 *
 * @api
 */
interface GrpcException extends Throwable
{
    /** The failure's code, a case of GrpcCode. */
    public ErrorCode $errorCode { get; }
}
