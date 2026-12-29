<?php

declare(strict_types=1);

namespace KaririCode\Grpc\Exception;

use KaririCode\Exception\ConfigurationException;

// ── Exception: ForeignMethodException ────────────────────────────────
// A descriptor given to another service (code 1945).
// ─────────────────────────────────────────────────────────────────────

/**
 * A method descriptor registered with a service it does not belong to.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-008): a kariricode/contract Configuration failure, code GRPC_1945
 * (GrpcCode::ForeignMethod). Its private constructor fixes the code; each
 * named constructor states one rule. It implements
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
 * use KaririCode\Grpc\Core\Server\MethodDescriptor;
 * use KaririCode\Grpc\Core\Server\ServiceRegistry;
 * use KaririCode\Grpc\Exception\ForeignMethodException;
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
 *
 * try {
 *     $registry->register($cart, new MethodDescriptor('shop.Orders', 'Place'));
 * } catch (ForeignMethodException $e) {
 *     $refused = $e;
 * }
 * assert(isset($refused));
 * assert($refused->path === '/shop.Orders/Place' && $refused->service === 'shop.Cart');
 * ```
 *
 * References: ADR-001; KaririCode Specification 4.8.1 §8.4; ADR-003,
 * ADR-008.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class ForeignMethodException extends ConfigurationException implements InvalidConfigurationException
{
    /** The method, as its :path. */
    public private(set) string $path = '';

    /** The service it was registered with. */
    public private(set) string $service = '';

    private function __construct(string $message)
    {
        parent::__construct(errorCode: GrpcCode::ForeignMethod, message: $message);
    }

    public static function ofAnotherService(string $path, string $service): self
    {
        $failure = new self('The method ' . self::quote($path) . ' does not belong to the service ' . self::quote($service) . '.');
        $failure->path = $path;
        $failure->service = $service;

        return $failure;
    }
}
