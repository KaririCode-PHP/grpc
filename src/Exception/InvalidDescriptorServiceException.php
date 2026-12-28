<?php

declare(strict_types=1);

namespace KaririCode\Grpc\Exception;

use KaririCode\Exception\ConfigurationException;

// ── Exception: InvalidDescriptorServiceException ─────────────────────
// A descriptor or handler with a malformed service name (code 1941).
// ─────────────────────────────────────────────────────────────────────

/**
 * A method descriptor or a service handler whose service name is not
 * dot-separated protobuf identifiers. The name comes from the
 * application's own code, quoted.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-008): a kariricode/contract Configuration failure, code GRPC_1941
 * (GrpcCode::InvalidDescriptorService). Its private constructor fixes the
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
 * use KaririCode\Grpc\Exception\InvalidDescriptorServiceException;
 *
 * try {
 *     new MethodDescriptor('shop/Cart', 'AddItem');
 * } catch (InvalidDescriptorServiceException $e) {
 *     $refused = $e;
 * }
 * assert(isset($refused));
 * assert($refused->service === 'shop/Cart');
 * ```
 *
 * References: ADR-001; KaririCode Specification 4.8.1 §8.4; ADR-003,
 * ADR-008.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class InvalidDescriptorServiceException extends ConfigurationException implements InvalidConfigurationException
{
    /** The service name given. */
    public private(set) string $service = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: GrpcCode::InvalidDescriptorService, message: $message);
    }

    public static function malformed(string $service): self
    {
        $failure = new self('The service name ' . self::quote($service) . ' is not dot-separated identifiers.');
        $failure->service = $service;

        return $failure;
    }
}
