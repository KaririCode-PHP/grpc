<?php

declare(strict_types=1);

namespace KaririCode\Grpc\Exception;

use KaririCode\Exception\ConfigurationException;

// ── Exception: DuplicateServiceException ─────────────────────────────
// A service registered twice (code 1943).
// ─────────────────────────────────────────────────────────────────────

/**
 * A service registered a second time on one registry.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-008): a kariricode/contract Configuration failure, code GRPC_1943
 * (GrpcCode::DuplicateService). Its private constructor fixes the code;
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
 * use KaririCode\Grpc\Contract\ServiceHandler;
 * use KaririCode\Grpc\Core\Message\GrpcRequest;
 * use KaririCode\Grpc\Core\Message\GrpcResponse;
 * use KaririCode\Grpc\Core\Server\ServiceRegistry;
 * use KaririCode\Grpc\Exception\DuplicateServiceException;
 *
 * $cart = new class implements ServiceHandler {
 *     public function serviceName(): string
 *     {
 *         return 'shop.Cart';
 *     }
 *     public function handle(string $method, GrpcRequest $request): GrpcResponse
 *     {
 *         return GrpcResponse::ok('{"items":2}');
 *     }
 * };
 * $registry = new ServiceRegistry();
 * $registry->register($cart);
 *
 * try {
 *     $registry->register($cart);
 * } catch (DuplicateServiceException $e) {
 *     $refused = $e;
 * }
 * assert(isset($refused));
 * assert($refused->service === 'shop.Cart');
 * ```
 *
 * References: ADR-001; KaririCode Specification 4.8.1 §8.4; ADR-003,
 * ADR-008.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class DuplicateServiceException extends ConfigurationException implements InvalidConfigurationException
{
    /** The service name. */
    public private(set) string $service = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: GrpcCode::DuplicateService, message: $message);
    }

    public static function registered(string $service): self
    {
        $failure = new self('The service ' . self::quote($service) . ' is already registered.');
        $failure->service = $service;

        return $failure;
    }
}
