<?php

declare(strict_types=1);

namespace KaririCode\Grpc\Exception;

use KaririCode\Exception\ConfigurationException;

// ── Exception: UnsupportedRequestException ───────────────────────────
// GrpcNormalizer given something other than a GrpcRequest (code 1950).
// ─────────────────────────────────────────────────────────────────────

/**
 * GrpcNormalizer::normalize() received something canNormalize() refuses.
 * The router asks canNormalize() first, so this marks a caller that
 * skipped that step (E-076).
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-008): a kariricode/contract Configuration failure, code GRPC_1950
 * (GrpcCode::NotAGrpcRequest). Its private constructor fixes the code;
 * each named constructor states one rule.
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
 * use KaririCode\Grpc\Exception\GrpcCode;
 * use KaririCode\Grpc\Exception\UnsupportedRequestException;
 * use KaririCode\Grpc\Integration\GrpcNormalizer;
 *
 * try {
 *     (new GrpcNormalizer())->normalize(new stdClass());
 * } catch (UnsupportedRequestException $e) {
 *     $refused = $e;
 * }
 * assert(isset($refused));
 * assert($refused->errorCode === GrpcCode::NotAGrpcRequest);
 * ```
 *
 * References: kariricode/router RequestNormalizer; ADR-001; KaririCode
 * Specification 4.8.1 §8.4; ADR-003, ADR-008.
 *
 * @see https://github.com/KaririCode-PHP/router
 *
 * @api
 */
final class UnsupportedRequestException extends ConfigurationException implements GrpcException
{
    private function __construct(string $message)
    {
        parent::__construct(errorCode: GrpcCode::NotAGrpcRequest, message: $message);
    }

    public static function notAGrpcRequest(): self
    {
        return new self('GrpcNormalizer normalizes GrpcRequest objects only.');
    }
}
