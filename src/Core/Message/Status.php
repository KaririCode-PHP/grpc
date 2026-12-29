<?php

declare(strict_types=1);

namespace KaririCode\Grpc\Core\Message;

use KaririCode\Contract\Result\ValidationError;
use KaririCode\Exception\Category;
use KaririCode\Exception\Failure;
use KaririCode\Grpc\Enum\StatusCode;

/**
 * The outcome of a call as the client receives it: the status code, a
 * message for the developer reading the error, and structured details for
 * the application. The transport sends the code as grpc-status and the
 * message percent-encoded as grpc-message (Wire\StatusMessage); encoding
 * the details as grpc-status-details-bin needs protobuf and is left to the
 * transport.
 *
 * ARFA 1.3: P1 (immutable outcome). Spec V4.3.3: final readonly.
 *
 * Preconditions: the message is written for clients: the factories use
 * fixed text, and an application that passes its own decides what the
 * client may read.
 *
 * Thread-safety: immutable; safe to share.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Exception\Failure;
 * use KaririCode\Grpc\Core\Message\Status;
 * use KaririCode\Grpc\Enum\StatusCode;
 *
 * $status = new Status(StatusCode::FailedPrecondition, 'Cart is checked out', [['cart' => 'c-7']]);
 * assert(!$status->isOk() && $status->details[0]['cart'] === 'c-7');
 *
 * // An unexpected exception: INTERNAL, without the internal text.
 * $mapped = Status::of(Failure::of(new LogicException('password rejected by db-01')));
 * assert($mapped->code === StatusCode::Internal);
 * assert(!str_contains($mapped->message, 'db-01'));
 * ```
 *
 * of() maps a kariricode/exception Failure as KaririCode Specification
 * ADR-001 sets: Validation and Protocol to INVALID_ARGUMENT; NotFound,
 * Unauthenticated, PermissionDenied, ResourceExhausted and
 * DeadlineExceeded to their namesakes; Conflict to ABORTED; Runtime to
 * UNAVAILABLE; the faults of the server to INTERNAL. The failure's text is
 * the message; its code, field errors and delay become details named after
 * google.rpc's ErrorInfo, BadRequest field violations and RetryInfo.
 *
 * References: gRPC status codes; gRPC over HTTP/2 (Status, Status-Message);
 * google/rpc/status.proto and error_details.proto; Google AIP-193;
 * KaririCode Specification ADR-001; ADR-001; ADR-007.
 *
 * @see https://grpc.io/docs/guides/error/
 *
 * @api
 */
final readonly class Status
{
    /**
     * @param list<array<string, scalar|null>> $details
     */
    public function __construct(
        public StatusCode $code,
        public string $message = '',
        public array $details = [],
    ) {}

    public function isOk(): bool
    {
        return $this->code->isOk();
    }

    public static function ok(): self
    {
        return new self(StatusCode::Ok);
    }

    public static function cancelled(string $message = 'Cancelled'): self
    {
        return new self(StatusCode::Cancelled, $message);
    }

    public static function invalidArgument(string $message = 'Invalid argument'): self
    {
        return new self(StatusCode::InvalidArgument, $message);
    }

    public static function notFound(string $message = 'Not found'): self
    {
        return new self(StatusCode::NotFound, $message);
    }

    public static function alreadyExists(string $message = 'Already exists'): self
    {
        return new self(StatusCode::AlreadyExists, $message);
    }

    public static function permissionDenied(string $message = 'Permission denied'): self
    {
        return new self(StatusCode::PermissionDenied, $message);
    }

    public static function resourceExhausted(string $message = 'Resource exhausted'): self
    {
        return new self(StatusCode::ResourceExhausted, $message);
    }

    public static function unauthenticated(string $message = 'Unauthenticated'): self
    {
        return new self(StatusCode::Unauthenticated, $message);
    }

    public static function unimplemented(string $message = 'Not implemented'): self
    {
        return new self(StatusCode::Unimplemented, $message);
    }

    public static function internal(string $message = 'Internal error'): self
    {
        return new self(StatusCode::Internal, $message);
    }

    public static function unavailable(string $message = 'Service unavailable'): self
    {
        return new self(StatusCode::Unavailable, $message);
    }

    public static function deadlineExceeded(string $message = 'Deadline exceeded'): self
    {
        return new self(StatusCode::DeadlineExceeded, $message);
    }

    /** The status of a kariricode/exception Failure (KaririCode Specification ADR-001, ADR-007). */
    public static function of(Failure $failure): self
    {
        $details = $failure->code === null ? [] : [['type' => 'ErrorInfo', 'reason' => $failure->code]];

        foreach ($failure->violations as $violation) {
            $details[] = self::fieldViolation($violation);
        }

        if ($failure->retryAfterSeconds !== null) {
            $details[] = ['type' => 'RetryInfo', 'retryDelaySeconds' => $failure->retryAfterSeconds];
        }

        return new self(code: self::codeOf($failure->category), message: $failure->message, details: $details);
    }

    /** @return array<string, scalar|null> */
    private static function fieldViolation(ValidationError $violation): array
    {
        return ['type' => 'FieldViolation', 'field' => $violation->field, 'description' => $violation->message, 'reason' => $violation->code];
    }

    private static function codeOf(Category $category): StatusCode
    {
        return match ($category) {
            Category::Validation, Category::Protocol => StatusCode::InvalidArgument,
            Category::NotFound => StatusCode::NotFound,
            Category::Unauthenticated => StatusCode::Unauthenticated,
            Category::PermissionDenied => StatusCode::PermissionDenied,
            Category::Conflict => StatusCode::Aborted,
            Category::ResourceExhausted => StatusCode::ResourceExhausted,
            Category::DeadlineExceeded => StatusCode::DeadlineExceeded,
            Category::Runtime => StatusCode::Unavailable,
            Category::Configuration, Category::ContainerFailure, Category::Internal => StatusCode::Internal,
        };
    }
}
