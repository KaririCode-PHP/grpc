<?php

declare(strict_types=1);

namespace KaririCode\Grpc\Contract;

use KaririCode\Grpc\Core\Message\GrpcRequest;
use KaririCode\Grpc\Core\Message\GrpcResponse;

/**
 * A step around every call a service receives, such as authentication,
 * logging or metrics; a call refused before that (a passed deadline, an
 * unknown method) does not reach it. It can read or replace the request, answer
 * without calling $next (an authentication failure), or read or replace
 * the response. Handler\InterceptorPipeline runs the steps in order, the
 * first outermost.
 *
 * ARFA 1.3: P2 (a stage of the call). Spec V4.3.3: an interface; $next is
 * a typed Closure.
 *
 * Preconditions: an interceptor calls $next at most once, and returns a
 * response either way. To end a call from deep inside, it may throw
 * KaririCode\Grpc\Exception\StatusException.
 *
 * Thread-safety: an interceptor is shared by every call; it keeps no
 * per-call state in properties.
 *
 * Side effects: those of the implementation.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Grpc\Contract\Interceptor;
 * use KaririCode\Grpc\Core\Message\GrpcRequest;
 * use KaririCode\Grpc\Core\Message\GrpcResponse;
 * use KaririCode\Grpc\Core\Message\Status;
 * use KaririCode\Grpc\Enum\StatusCode;
 *
 * $requireApiKey = new class implements Interceptor {
 *     public function intercept(GrpcRequest $request, Closure $next): GrpcResponse
 *     {
 *         return $request->metadata->get('x-api-key') === 'k-123'
 *             ? $next($request)
 *             : GrpcResponse::error(Status::unauthenticated());
 *     }
 * };
 *
 * $response = $requireApiKey->intercept(
 *     GrpcRequest::fromPath('/shop.Cart/AddItem'),
 *     static fn (GrpcRequest $r): GrpcResponse => GrpcResponse::ok(),
 * );
 * assert($response->status->code === StatusCode::Unauthenticated);
 * ```
 *
 * References: gRPC interceptors (grpc-go, grpc-java); ADR-001.
 *
 * @see https://grpc.io/docs/guides/interceptors/
 *
 * @api
 */
interface Interceptor
{
    /**
     * @param \Closure(GrpcRequest): GrpcResponse $next the rest of the pipeline
     */
    public function intercept(GrpcRequest $request, \Closure $next): GrpcResponse;
}
