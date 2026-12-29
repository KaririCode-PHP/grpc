<?php

declare(strict_types=1);

namespace KaririCode\Grpc\Exception;

use KaririCode\Exception\ValidationException;

// ── Exception: InvalidServiceNameException ───────────────────────────
// A service name of the wrong form (code 1913).
// ─────────────────────────────────────────────────────────────────────

/**
 * A service name in a request that is not dot-separated protobuf
 * identifiers. The name is not repeated (E-047).
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-008): a kariricode/contract Validation failure, code GRPC_1913
 * (GrpcCode::InvalidServiceName). Its private constructor fixes the code;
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
 * use KaririCode\Grpc\Core\Message\GrpcRequest;
 * use KaririCode\Grpc\Exception\GrpcCode;
 * use KaririCode\Grpc\Exception\InvalidServiceNameException;
 *
 * try {
 *     new GrpcRequest(service: 'shop/Cart', method: 'AddItem');
 * } catch (InvalidServiceNameException $e) {
 *     $refused = $e;
 * }
 * assert(isset($refused));
 * assert($refused->errorCode === GrpcCode::InvalidServiceName);
 * ```
 *
 * References: gRPC over HTTP/2 (doc/PROTOCOL-HTTP2.md); ADR-002;
 * KaririCode Specification 4.8.1 §8.4; ADR-003, ADR-008.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class InvalidServiceNameException extends ValidationException implements InvalidMessageException
{
    private function __construct(string $message)
    {
        parent::__construct(errorCode: GrpcCode::InvalidServiceName, message: $message);
    }

    public static function malformed(): self
    {
        return new self('A service name is dot-separated identifiers, such as "shop.Cart".');
    }
}
