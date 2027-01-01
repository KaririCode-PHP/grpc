<?php

declare(strict_types=1);

namespace KaririCode\Grpc\Core\Handler;

use KaririCode\Exception\Failure;
use KaririCode\Grpc\Contract\ServiceHandler;
use KaririCode\Grpc\Core\Message\GrpcRequest;
use KaririCode\Grpc\Core\Message\GrpcResponse;
use KaririCode\Grpc\Core\Message\Status;
use KaririCode\Grpc\Core\Server\ServiceRegistry;
use KaririCode\Grpc\Core\Server\SystemClock;
use KaririCode\Grpc\Enum\CallType;
use KaririCode\Grpc\Exception\StatusException;
use Psr\Clock\ClockInterface;

/**
 * Serves unary calls: finds the service, runs the interceptors and the
 * service's handle(), and turns every outcome into a response. A call
 * whose deadline has passed gets DEADLINE_EXCEEDED, before the work and
 * after it, whether the client, the DeadlinePolicy or an interceptor set it;
 * an unknown service, a method a described service does not
 * declare, and a streaming method get UNIMPLEMENTED; a StatusException
 * becomes its status; any other exception becomes the status of its
 * kariricode/exception Failure (Status::of(), KaririCode Specification
 * ADR-001): a NotFound is NOT_FOUND, an open circuit UNAVAILABLE. A fault
 * of the server goes to the error reporter and becomes INTERNAL with a
 * generic message, so its text never reaches the client. So does an
 * exception whose clientMessage() throws: both go to the reporter.
 *
 * ARFA 1.3: P2 (the dispatch stage). Spec V4.3.3: final readonly.
 *
 * Preconditions: the registry is complete before the first call. The
 * reporter returns quickly; an exception it throws is dropped.
 *
 * Thread-safety: immutable; safe to share between calls.
 *
 * Side effects: those of the interceptors and services; calls the
 * reporter for each fault of the server.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Grpc\Contract\ServiceHandler;
 * use KaririCode\Grpc\Core\Handler\UnaryHandler;
 * use KaririCode\Grpc\Core\Message\GrpcRequest;
 * use KaririCode\Grpc\Core\Message\GrpcResponse;
 * use KaririCode\Grpc\Core\Server\MethodDescriptor;
 * use KaririCode\Grpc\Core\Server\ServiceRegistry;
 * use KaririCode\Grpc\Enum\StatusCode;
 *
 * $registry = new ServiceRegistry();
 * $registry->register(new class implements ServiceHandler {
 *     public function serviceName(): string
 *     {
 *         return 'shop.Cart';
 *     }
 *     public function handle(string $method, GrpcRequest $request): GrpcResponse
 *     {
 *         return GrpcResponse::ok('{"items":2}');
 *     }
 * }, new MethodDescriptor('shop.Cart', 'Get'));
 * $handler = new UnaryHandler($registry);
 *
 * assert($handler->handle(GrpcRequest::fromPath('/shop.Cart/Get'))->isOk());
 *
 * $unknown = $handler->handle(GrpcRequest::fromPath('/shop.Cart/Drop'));
 * assert($unknown->status->code === StatusCode::Unimplemented);
 * ```
 *
 * References: gRPC status codes (UNIMPLEMENTED, DEADLINE_EXCEEDED,
 * INTERNAL); gRPC deadlines; ADR-001.
 *
 * @see https://grpc.io/docs/guides/deadlines/
 *
 * @api
 */
final readonly class UnaryHandler
{
    /**
     * @param (\Closure(\Throwable, GrpcRequest): void)|null $onError reporter for the faults of the server
     * @param DeadlinePolicy $deadlines the deadline of calls that name none, and the longest one
     */
    public function __construct(
        private ServiceRegistry $registry,
        private InterceptorPipeline $pipeline = new InterceptorPipeline(),
        private ClockInterface $clock = new SystemClock(),
        private ?\Closure $onError = null,
        private DeadlinePolicy $deadlines = new DeadlinePolicy(),
    ) {}

    public function handle(GrpcRequest $request): GrpcResponse
    {
        $received = $this->clock->now();
        $request = $this->deadlines->applied($request, $received);

        if ($request->isDeadlineExceeded($received)) {
            return GrpcResponse::error(Status::deadlineExceeded());
        }

        $service = $this->registry->resolve($request->service);

        if ($service === null) {
            return GrpcResponse::error(Status::unimplemented('Unknown service'));
        }

        $refusal = $this->refusal($request);

        if ($refusal !== null) {
            return GrpcResponse::error($refusal);
        }

        $response = $this->dispatch($service, $request);
        $answered = $this->clock->now();

        return $request->isDeadlineExceeded($answered) ? GrpcResponse::error(Status::deadlineExceeded()) : $response;
    }

    /** The service's own answer, unless an interceptor gave the call another deadline, which has passed before the work or after it. */
    private function served(ServiceHandler $service, GrpcRequest $request, GrpcRequest $received): GrpcResponse
    {
        if ($request->deadline === $received->deadline) {
            return $service->handle($request->method, $request);
        }

        $reached = $this->clock->now();

        if ($request->isDeadlineExceeded($reached)) {
            return GrpcResponse::error(Status::deadlineExceeded());
        }

        $response = $service->handle($request->method, $request);
        $answered = $this->clock->now();

        return $request->isDeadlineExceeded($answered) ? GrpcResponse::error(Status::deadlineExceeded()) : $response;
    }

    /** Why a call to a known service is not served here, or null to serve it. */
    private function refusal(GrpcRequest $request): ?Status
    {
        $descriptor = $this->registry->resolveMethod($request->path());

        if ($descriptor === null) {
            return $this->registry->describes($request->service) ? Status::unimplemented('Unknown method') : null;
        }

        return $descriptor->callType === CallType::Unary ? null : Status::unimplemented('Streaming calls are not served by this handler');
    }

    private function dispatch(ServiceHandler $service, GrpcRequest $request): GrpcResponse
    {
        try {
            return $this->pipeline->process($request, fn(GrpcRequest $reached): GrpcResponse => $this->served(service: $service, request: $reached, received: $request));
        } catch (StatusException $e) {
            return GrpcResponse::error($e->status);
        } catch (\Throwable $e) {
            return GrpcResponse::error(Status::of($this->classified($e, $request)));
        }
    }

    /** The Failure of the exception, reported when it is a fault of the server. */
    private function classified(\Throwable $error, GrpcRequest $request): Failure
    {
        try {
            $failure = Failure::of($error);
        } catch (\Throwable $broken) {
            // Its clientMessage(), code of the application, threw: what it says is as unknown as a fault of the server
            $this->report($error, $request);
            $this->report($broken, $request);

            return Failure::of(new \ErrorException('An exception whose clientMessage() throws.'));
        }

        if (!$failure->category->isClientFault()) {
            $this->report($error, $request);
        }

        return $failure;
    }

    private function report(\Throwable $error, GrpcRequest $request): void
    {
        if ($this->onError === null) {
            return;
        }

        try {
            ($this->onError)($error, $request);
        } catch (\Throwable) {
            // The reporter itself failed; the client still gets INTERNAL.
        }
    }
}
