<?php

declare(strict_types=1);

namespace KaririCode\Grpc\Contract;

use KaririCode\Grpc\Core\Message\GrpcRequest;
use KaririCode\Grpc\Core\Message\GrpcResponse;

/**
 * One gRPC service: its package-qualified name and the code behind its
 * methods. Server\ServiceRegistry finds it by name, and
 * Handler\UnaryHandler calls handle() with the method of the request.
 *
 * ARFA 1.3: P2 (the end of the call pipeline). Spec V4.3.3: an interface.
 *
 * Preconditions: serviceName() is dot-separated identifiers and never
 * changes. handle() answers a method it does not know with
 * Status::unimplemented(); a service registered with method descriptors
 * never sees an unknown method.
 *
 * Thread-safety: one instance serves every call; per-call state stays in
 * locals.
 *
 * Side effects: those of the service.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Grpc\Contract\ServiceHandler;
 * use KaririCode\Grpc\Core\Handler\UnaryHandler;
 * use KaririCode\Grpc\Core\Message\GrpcRequest;
 * use KaririCode\Grpc\Core\Message\GrpcResponse;
 * use KaririCode\Grpc\Core\Server\ServiceRegistry;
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
 *
 * $registry = new ServiceRegistry();
 * $registry->register($cart);
 * $response = (new UnaryHandler($registry))->handle(GrpcRequest::fromPath('/shop.Cart/Get'));
 *
 * assert($response->isOk() && $response->message === '{"items":2}');
 * ```
 *
 * References: gRPC concepts (service definition); ADR-001.
 *
 * @see https://grpc.io/docs/what-is-grpc/core-concepts/#service-definition
 *
 * @api
 */
interface ServiceHandler
{
    public function serviceName(): string;

    public function handle(string $method, GrpcRequest $request): GrpcResponse;
}
