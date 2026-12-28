<?php

declare(strict_types=1);

namespace KaririCode\Grpc\Exception;

use KaririCode\Exception\ValidationException;

// ── Exception: MalformedJsonException ────────────────────────────────
// A JSON message that does not parse (code 1918).
// ─────────────────────────────────────────────────────────────────────

/**
 * A message of application/grpc+json that is not valid JSON. The bytes are
 * not repeated (E-047).
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-008): a kariricode/contract Validation failure, code GRPC_1918
 * (GrpcCode::MalformedJson). Its private constructor fixes the code; each
 * named constructor states one rule. It implements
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
 * use KaririCode\Grpc\Core\Codec\JsonCodec;
 * use KaririCode\Grpc\Exception\GrpcCode;
 * use KaririCode\Grpc\Exception\MalformedJsonException;
 *
 * try {
 *     (new JsonCodec())->decode('{"sku":');
 * } catch (MalformedJsonException $e) {
 *     $refused = $e;
 * }
 * assert(isset($refused));
 * assert($refused->errorCode === GrpcCode::MalformedJson);
 * ```
 *
 * References: RFC 8259; ADR-002; KaririCode Specification 4.8.1 §8.4;
 * ADR-003, ADR-008.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class MalformedJsonException extends ValidationException implements InvalidMessageException
{
    private function __construct(string $message)
    {
        parent::__construct(errorCode: GrpcCode::MalformedJson, message: $message);
    }

    public static function inMessage(): self
    {
        return new self('The message is not valid JSON.');
    }
}
