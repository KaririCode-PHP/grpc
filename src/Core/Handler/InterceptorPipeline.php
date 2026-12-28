<?php

declare(strict_types=1);

namespace KaririCode\Grpc\Core\Handler;

use KaririCode\Grpc\Contract\Interceptor;
use KaririCode\Grpc\Core\Message\GrpcRequest;
use KaririCode\Grpc\Core\Message\GrpcResponse;

/**
 * The interceptors every call passes through, in order: the first is the
 * outermost, so it sees the request first and the response last. with()
 * returns a new pipeline, so one built at bootstrap can be shared.
 *
 * ARFA 1.3: P1 (immutable), P2 (onion-model composition). Spec V4.3.3:
 * final readonly.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable; safe to share.
 *
 * Side effects: those of the interceptors and the handler.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Grpc\Contract\Interceptor;
 * use KaririCode\Grpc\Core\Handler\InterceptorPipeline;
 * use KaririCode\Grpc\Core\Message\GrpcRequest;
 * use KaririCode\Grpc\Core\Message\GrpcResponse;
 *
 * $tag = static fn (string $name): Interceptor => new class ($name) implements Interceptor {
 *     public function __construct(private string $name) {}
 *     public function intercept(GrpcRequest $request, Closure $next): GrpcResponse
 *     {
 *         $response = $next($request);
 *
 *         return $response->withMessage($response->message . ' ' . $this->name);
 *     }
 * };
 *
 * $pipeline = (new InterceptorPipeline())->with($tag('outer'))->with($tag('inner'));
 * $response = $pipeline->process(
 *     GrpcRequest::fromPath('/shop.Cart/AddItem'),
 *     static fn (): GrpcResponse => GrpcResponse::ok('handled'),
 * );
 * assert($response->message === 'handled inner outer');   // the first one sees the response last
 * ```
 *
 * References: gRPC interceptors; ADR-001.
 *
 * @see https://grpc.io/docs/guides/interceptors/
 *
 * @api
 */
final readonly class InterceptorPipeline implements \Countable
{
    /**
     * @param list<Interceptor> $interceptors the outermost first
     */
    public function __construct(private array $interceptors = []) {}

    public function with(Interceptor $interceptor): self
    {
        return new self([...$this->interceptors, $interceptor]);
    }

    /**
     * @param \Closure(GrpcRequest): GrpcResponse $handler the step after the last interceptor
     */
    public function process(GrpcRequest $request, \Closure $handler): GrpcResponse
    {
        $next = $handler;

        foreach (array_reverse($this->interceptors) as $interceptor) {
            $next = static fn(GrpcRequest $request): GrpcResponse => $interceptor->intercept($request, $next);
        }

        return $next($request);
    }

    public function isEmpty(): bool
    {
        return $this->interceptors === [];
    }

    #[\Override]
    public function count(): int
    {
        return count($this->interceptors);
    }
}
