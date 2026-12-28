<?php

declare(strict_types=1);

namespace KaririCode\Grpc\Exception;

use KaririCode\Exception\ConfigurationException;

// ── Exception: UnencodableJsonException ──────────────────────────────
// A message JSON cannot hold (code 1920).
// ─────────────────────────────────────────────────────────────────────

/**
 * JsonCodec::encode() was given data JSON cannot hold: invalid UTF-8, INF
 * or NAN, or nesting deeper than 512. The code that built the message
 * fixes it (E-076), so a call answers INTERNAL and the failure goes to
 * onError.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-008): a kariricode/contract Configuration failure, code GRPC_1920
 * (GrpcCode::UnencodableJson). Its private constructor fixes the code;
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
 * use KaririCode\Grpc\Core\Codec\JsonCodec;
 * use KaririCode\Grpc\Exception\GrpcCode;
 * use KaririCode\Grpc\Exception\UnencodableJsonException;
 *
 * try {
 *     (new JsonCodec())->encode(['ratio' => NAN]);
 * } catch (UnencodableJsonException $e) {
 *     $refused = $e;
 * }
 * assert(isset($refused));
 * assert($refused->errorCode === GrpcCode::UnencodableJson);
 * ```
 *
 * References: RFC 8259; ADR-002; KaririCode Specification 4.8.1 §8.4;
 * ADR-003, ADR-008.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class UnencodableJsonException extends ConfigurationException implements InvalidMessageException
{
    private function __construct(string $message)
    {
        parent::__construct(errorCode: GrpcCode::UnencodableJson, message: $message);
    }

    public static function forMessage(): self
    {
        return new self('The message cannot be encoded as JSON: invalid UTF-8, a non-finite number or too deep.');
    }
}
