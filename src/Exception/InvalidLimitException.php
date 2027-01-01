<?php

declare(strict_types=1);

namespace KaririCode\Grpc\Exception;

use KaririCode\Exception\ConfigurationException;

// ── Exception: InvalidLimitException ─────────────────────────────────
// A size limit below one (code 1940).
// ─────────────────────────────────────────────────────────────────────

/**
 * A size limit below one byte. The limit is named, quoted, as the
 * constructor names it.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-008): a kariricode/contract Configuration failure, code GRPC_1940
 * (GrpcCode::NonPositiveLimit). Its private constructor fixes the code;
 * each named constructor states one rule. It implements
 * InvalidConfigurationException, so a catch of that name takes it with the
 * other failures of its block.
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
 * use KaririCode\Grpc\Core\Wire\MessageFramer;
 * use KaririCode\Grpc\Exception\InvalidLimitException;
 *
 * try {
 *     new MessageFramer(maxMessageSize: 0);
 * } catch (InvalidLimitException $e) {
 *     $refused = $e;
 * }
 * assert(isset($refused));
 * assert($refused->limit === 'maxMessageSize');
 * ```
 *
 * References: ADR-006; KaririCode Specification 4.8.1 §8.4; ADR-003,
 * ADR-008.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class InvalidLimitException extends ConfigurationException implements InvalidConfigurationException
{
    /** The limit, as the constructor names it. */
    public private(set) string $limit = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: GrpcCode::NonPositiveLimit, message: $message);
    }

    public static function belowOne(string $limit): self
    {
        $failure = new self('The limit ' . self::quote($limit) . ' must be at least 1.');
        $failure->limit = $limit;

        return $failure;
    }

    public static function notAPositiveTime(string $limit): self
    {
        $failure = new self('The limit ' . self::quote($limit) . ' must be a finite number of seconds above 0.');
        $failure->limit = $limit;

        return $failure;
    }
}
