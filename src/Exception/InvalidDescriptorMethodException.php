<?php

declare(strict_types=1);

namespace KaririCode\Grpc\Exception;

use KaririCode\Exception\ConfigurationException;

// ── Exception: InvalidDescriptorMethodException ──────────────────────
// A descriptor with a malformed method name (code 1942).
// ─────────────────────────────────────────────────────────────────────

/**
 * A method descriptor whose method name is not one protobuf identifier.
 * The name comes from the application's own code, quoted.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-008): a kariricode/contract Configuration failure, code GRPC_1942
 * (GrpcCode::InvalidDescriptorMethod). Its private constructor fixes the
 * code; each named constructor states one rule. It implements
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
 * use KaririCode\Grpc\Core\Server\MethodDescriptor;
 * use KaririCode\Grpc\Exception\InvalidDescriptorMethodException;
 *
 * try {
 *     new MethodDescriptor('shop.Cart', 'Add.Item');
 * } catch (InvalidDescriptorMethodException $e) {
 *     $refused = $e;
 * }
 * assert(isset($refused));
 * assert($refused->method === 'Add.Item');
 * ```
 *
 * References: ADR-001; KaririCode Specification 4.8.1 §8.4; ADR-003,
 * ADR-008.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class InvalidDescriptorMethodException extends ConfigurationException implements InvalidConfigurationException
{
    /** The method name given. */
    public private(set) string $method = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: GrpcCode::InvalidDescriptorMethod, message: $message);
    }

    public static function malformed(string $method): self
    {
        $failure = new self('The method name ' . self::quote($method) . ' is not one identifier.');
        $failure->method = $method;

        return $failure;
    }
}
