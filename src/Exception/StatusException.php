<?php

declare(strict_types=1);

namespace KaririCode\Grpc\Exception;

use KaririCode\Exception\RuntimeException;
use KaririCode\Grpc\Core\Message\Status;

// ── Exception: StatusException ───────────────────────────────────────
// A call ended with a gRPC status (code 1900).
// ─────────────────────────────────────────────────────────────────────

/**
 * Ends a call with a gRPC status from anywhere in a service or an
 * interceptor: UnaryHandler catches it and answers with its status, as if
 * the handler had returned GrpcResponse::error($status). The status
 * message and details are the application's, written for the client; the
 * exception message names only the status code.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-008): a kariricode/contract Runtime failure, code GRPC_1900
 * (GrpcCode::CallFailed). Its private constructor fixes the code; each
 * named constructor states one rule.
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
 * use KaririCode\Grpc\Core\Message\Status;
 * use KaririCode\Grpc\Enum\StatusCode;
 * use KaririCode\Grpc\Exception\StatusException;
 *
 * $users = [1 => 'Ana'];
 *
 * try {
 *     $user = $users[7] ?? throw StatusException::failed(Status::notFound('No such user'));
 * } catch (StatusException $e) {
 *     $refused = $e;   // UnaryHandler does this and answers with the status
 * }
 * assert(isset($refused));
 * assert($refused->status->code === StatusCode::NotFound);
 * assert($refused->status->message === 'No such user');
 * ```
 *
 * References: gRPC status codes; ADR-001; KaririCode Specification 4.8.1
 * §8.4; ADR-003, ADR-008.
 *
 * @see https://grpc.io/docs/guides/error/
 *
 * @api
 */
final class StatusException extends RuntimeException implements GrpcException
{
    /** The status the client receives. */
    public private(set) Status $status;

    private function __construct(Status $status)
    {
        parent::__construct(errorCode: GrpcCode::CallFailed, message: 'The call failed with status ' . self::quote($status->code->name) . '.');
        $this->status = $status;
    }

    /** The call ends with this status; an OK status reaches the client as an error response without a message. */
    public static function failed(Status $status): self
    {
        return new self($status);
    }
}
