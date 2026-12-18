<?php

declare(strict_types=1);

namespace KaririCode\Grpc\Exception;

use KaririCode\Exception\ConfigurationException;

// ── Exception: DuplicateMethodException ──────────────────────────────
// A method described twice (code 1944).
// ─────────────────────────────────────────────────────────────────────

/**
 * A method described twice in one registration.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-008): a kariricode/contract Configuration failure, code GRPC_1944
 * (GrpcCode::DuplicateMethod). Its private constructor fixes the code;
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
 *     $registry->register($cart, $addItem, $addItem);   // DuplicateMethodException GRPC_1944
 *
 * References: ADR-001; KaririCode Specification 4.8.1 §8.4; ADR-003,
 * ADR-008.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class DuplicateMethodException extends ConfigurationException implements InvalidConfigurationException
{
    /** The method, as its :path. */
    public private(set) string $path = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: GrpcCode::DuplicateMethod, message: $message);
    }

    public static function describedTwice(string $path): self
    {
        $failure = new self('The method ' . self::quote($path) . ' is described twice.');
        $failure->path = $path;

        return $failure;
    }
}
