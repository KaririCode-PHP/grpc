<?php

declare(strict_types=1);

namespace KaririCode\Grpc\Tests\Unit\Core\Handler;

use KaririCode\Grpc\Core\Handler\DeadlinePolicy;
use KaririCode\Grpc\Core\Handler\InterceptorPipeline;
use KaririCode\Grpc\Core\Handler\UnaryHandler;
use KaririCode\Grpc\Core\Message\GrpcRequest;
use KaririCode\Grpc\Core\Message\GrpcResponse;
use KaririCode\Grpc\Core\Message\Status;
use KaririCode\Grpc\Core\Server\MethodDescriptor;
use KaririCode\Grpc\Core\Server\ServiceRegistry;
use KaririCode\Grpc\Enum\CallType;
use KaririCode\Grpc\Enum\StatusCode;
use KaririCode\Grpc\Exception\StatusException;
use KaririCode\Grpc\Tests\Support\CallbackInterceptor;
use KaririCode\Grpc\Tests\Support\CallbackService;
use KaririCode\Grpc\Tests\Support\FixedClock;
use KaririCode\Grpc\Tests\Support\SteppingClock;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(UnaryHandler::class)]
final class UnaryHandlerTest extends TestCase
{
    private const string NOW = '2026-11-27 12:00:00';

    #[Test]
    public function aCallGoesThroughTheInterceptorsToTheService(): void
    {
        $service = new CallbackService('shop.Cart', ['AddItem' => static fn(GrpcRequest $request): GrpcResponse => GrpcResponse::ok('added ' . $request->message)]);
        $pipeline = (new InterceptorPipeline())->with(new CallbackInterceptor(static fn(GrpcRequest $request, \Closure $next): GrpcResponse => $next($request->withMessage(strtoupper($request->message)))));

        $response = $this->handler($service, pipeline: $pipeline)->handle(new GrpcRequest('shop.Cart', 'AddItem', 'sku'));

        self::assertTrue($response->isOk());
        self::assertSame('added SKU', $response->message);
        self::assertSame(['AddItem'], $service->calls);
    }

    #[Test]
    #[Group('fail-closed')]
    public function anUnknownServiceIsUnimplemented(): void
    {
        $response = $this->handler(new CallbackService('shop.Cart'))->handle(new GrpcRequest('shop.Orders', 'List'));

        self::assertSame(StatusCode::Unimplemented, $response->status->code);
        self::assertSame('Unknown service', $response->status->message);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aDescribedServiceNeverSeesAnUnknownMethod(): void
    {
        $service = new CallbackService('shop.Cart');
        $handler = $this->handler($service, [new MethodDescriptor('shop.Cart', 'AddItem')]);

        $unknown = $handler->handle(new GrpcRequest('shop.Cart', 'Delete'));
        $known = $handler->handle(new GrpcRequest('shop.Cart', 'AddItem'));

        self::assertSame(StatusCode::Unimplemented, $unknown->status->code);
        self::assertSame('Unknown method', $unknown->status->message);
        self::assertTrue($known->isOk());
        self::assertSame(['AddItem'], $service->calls);
    }

    #[Test]
    public function anUndescribedServiceDecidesItsMethods(): void
    {
        $service = new CallbackService('shop.Cart');

        $response = $this->handler($service)->handle(new GrpcRequest('shop.Cart', 'Anything', 'm'));

        self::assertTrue($response->isOk());
        self::assertSame(['Anything'], $service->calls);
    }

    #[Test]
    #[Group('fail-closed')]
    public function streamingMethodsAreNotServedHere(): void
    {
        $service = new CallbackService('shop.Cart');
        $handler = $this->handler($service, [new MethodDescriptor('shop.Cart', 'Watch', CallType::ServerStreaming)]);

        $response = $handler->handle(new GrpcRequest('shop.Cart', 'Watch'));

        self::assertSame(StatusCode::Unimplemented, $response->status->code);
        self::assertSame('Streaming calls are not served by this handler', $response->status->message);
        self::assertSame([], $service->calls);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aCallPastItsDeadlineIsNotStarted(): void
    {
        $service = new CallbackService('shop.Cart');
        $request = (new GrpcRequest('shop.Cart', 'AddItem'))->withDeadline(new \DateTimeImmutable(self::NOW, new \DateTimeZone('UTC')));

        $response = $this->handler($service)->handle($request);

        self::assertSame(StatusCode::DeadlineExceeded, $response->status->code);
        self::assertSame([], $service->calls);
    }

    #[Test]
    #[Group('fail-closed')]
    public function aCallThatOutlivesItsDeadlineEndsWithDeadlineExceeded(): void
    {
        $service = new CallbackService('shop.Cart');
        $deadline = new \DateTimeImmutable('2026-11-27 12:00:01', new \DateTimeZone('UTC'));
        $handler = new UnaryHandler(self::registry($service), clock: new SteppingClock('2026-11-27 12:00:00', '2026-11-27 12:00:02'));

        $response = $handler->handle((new GrpcRequest('shop.Cart', 'AddItem', 'late'))->withDeadline($deadline));

        self::assertSame(StatusCode::DeadlineExceeded, $response->status->code);
        self::assertSame('', $response->message, 'the late answer is dropped');
        self::assertSame(['AddItem'], $service->calls);
    }

    #[Test]
    public function aCallWithinItsDeadlineIsServed(): void
    {
        $deadline = new \DateTimeImmutable('2026-11-27 12:00:01', new \DateTimeZone('UTC'));
        $handler = new UnaryHandler(self::registry(new CallbackService('shop.Cart')), clock: new SteppingClock('2026-11-27 12:00:00', '2026-11-27 12:00:00.999999'));

        self::assertTrue($handler->handle((new GrpcRequest('shop.Cart', 'AddItem'))->withDeadline($deadline))->isOk());
    }

    #[Test]
    #[Group('fail-closed')]
    public function aStatusExceptionBecomesItsStatus(): void
    {
        $status = Status::notFound('No such cart');
        $fromService = new CallbackService('shop.Cart', ['Get' => static fn(): GrpcResponse => throw StatusException::failed($status)]);
        $fromInterceptor = (new InterceptorPipeline())->with(new CallbackInterceptor(static fn(): GrpcResponse => throw StatusException::failed(Status::permissionDenied())));

        self::assertSame($status, $this->handler($fromService)->handle(new GrpcRequest('shop.Cart', 'Get'))->status);
        self::assertSame(StatusCode::PermissionDenied, $this->handler(new CallbackService(), pipeline: $fromInterceptor)->handle(new GrpcRequest('shop.Cart', 'Get'))->status->code);
    }

    #[Test]
    #[Group('fail-closed')]
    public function anyOtherExceptionIsReportedAndBecomesAFixedInternalError(): void
    {
        /** @var \ArrayObject<int, array{\Throwable, GrpcRequest}> $reports */
        $reports = new \ArrayObject();
        $failure = new \LogicException('SQLSTATE[42S02]: table secrets missing');
        $service = new CallbackService('shop.Cart', ['Get' => static fn(): GrpcResponse => throw $failure]);
        $request = new GrpcRequest('shop.Cart', 'Get');
        $handler = new UnaryHandler(self::registry($service), clock: new FixedClock(self::NOW), onError: static function (\Throwable $error, GrpcRequest $failed) use ($reports): void {
            $reports[] = [$error, $failed];
        });

        $response = $handler->handle($request);

        self::assertSame(StatusCode::Internal, $response->status->code);
        self::assertSame('The server could not complete the request.', $response->status->message, 'no exception text reaches the client');
        self::assertSame([[$failure, $request]], $reports->getArrayCopy());
    }

    #[Test]
    #[Group('fail-closed')]
    public function anInterceptorThatFailsNeverLetsTheCallReachTheService(): void
    {
        $service = new CallbackService('shop.Cart');
        $broken = (new InterceptorPipeline())->with(new CallbackInterceptor(static fn(): GrpcResponse => throw new \RuntimeException('the certificate store is down')));

        $response = $this->handler($service, pipeline: $broken)->handle(new GrpcRequest('shop.Cart', 'Get'));

        self::assertSame(StatusCode::Internal, $response->status->code);
        self::assertSame('The server could not complete the request.', $response->status->message);
        self::assertSame([], $service->calls);
    }

    #[Test]
    public function aFamilyExceptionGetsTheStatusOfItsCategoryAndIsNotReported(): void
    {
        /** @var \ArrayObject<int, \Throwable> $reports */
        $reports = new \ArrayObject();
        $missing = new class ('[CT_7210] No cart has that id.') extends \OutOfBoundsException implements \KaririCode\Contract\Exception\NotFound {};
        $service = new CallbackService('shop.Cart', ['Get' => static fn(): GrpcResponse => throw $missing]);
        $handler = new UnaryHandler(self::registry($service), clock: new FixedClock(self::NOW), onError: static function (\Throwable $error) use ($reports): void {
            $reports[] = $error;
        });

        $response = $handler->handle(new GrpcRequest('shop.Cart', 'Get'));

        self::assertSame(StatusCode::NotFound, $response->status->code);
        self::assertSame('No cart has that id.', $response->status->message);
        self::assertSame([['type' => 'ErrorInfo', 'reason' => 'CT_7210']], $response->status->details);
        self::assertSame([], $reports->getArrayCopy(), 'a fault the caller can act on is not reported');
    }

    #[Test]
    #[Group('fail-closed')]
    public function aFailingReporterStillAnswersInternal(): void
    {
        $service = new CallbackService('shop.Cart', ['Get' => static fn(): GrpcResponse => throw new \RuntimeException('boom')]);
        $handler = new UnaryHandler(self::registry($service), onError: static fn(): never => throw new \RuntimeException('the logger is down'));

        self::assertSame(StatusCode::Internal, $handler->handle(new GrpcRequest('shop.Cart', 'Get'))->status->code);
        self::assertSame(StatusCode::Internal, $this->handler($service)->handle(new GrpcRequest('shop.Cart', 'Get'))->status->code, 'and without a reporter');
    }

    /**
     * @param list<MethodDescriptor> $descriptors
     */
    private function handler(CallbackService $service, array $descriptors = [], InterceptorPipeline $pipeline = new InterceptorPipeline()): UnaryHandler
    {
        return new UnaryHandler(self::registry($service, ...$descriptors), $pipeline, new FixedClock(self::NOW));
    }

    private static function registry(CallbackService $service, MethodDescriptor ...$descriptors): ServiceRegistry
    {
        $registry = new ServiceRegistry();
        $registry->register($service, ...$descriptors);

        return $registry;
    }

    /** handle() threw the second exception, although the client has to get a status for every outcome. */
    #[Test]
    #[Group('fail-closed')]
    public function anExceptionWhoseClientMessageThrowsIsReportedWithThatFailureAndBecomesInternal(): void
    {
        $broken = new \RuntimeException('the text cannot be built');
        $failure = new class ('A detail only the log may see.', $broken) extends \OutOfBoundsException implements \KaririCode\Contract\Exception\ClientSafe, \KaririCode\Contract\Exception\NotFound {
            public function __construct(string $message, private readonly \Throwable $broken)
            {
                parent::__construct($message);
            }

            #[\Override]
            public function clientMessage(): string
            {
                throw $this->broken;
            }
        };
        /** @var \ArrayObject<int, \Throwable> $reports */
        $reports = new \ArrayObject();
        $service = new CallbackService('shop.Cart', ['Get' => static fn(): GrpcResponse => throw $failure]);
        $handler = new UnaryHandler(self::registry($service), clock: new FixedClock(self::NOW), onError: static function (\Throwable $error) use ($reports): void {
            $reports[] = $error;
        });

        $response = $handler->handle(new GrpcRequest('shop.Cart', 'Get'));

        self::assertSame(StatusCode::Internal, $response->status->code);
        self::assertSame('The server could not complete the request.', $response->status->message);
        self::assertSame([$failure, $broken], $reports->getArrayCopy());
    }

    #[Test]
    #[Group('fail-closed')]
    public function theDeadlineThatAnInterceptorSetsIsCheckedBeforeTheWorkAndAfterIt(): void
    {
        $at = static fn(string $time): \DateTimeImmutable => new \DateTimeImmutable($time, new \DateTimeZone('UTC'));
        $shorter = (new InterceptorPipeline())->with(new CallbackInterceptor(static fn(GrpcRequest $request, \Closure $next): GrpcResponse => $next($request->withDeadline($at('2026-11-27 12:00:05')))));
        $outcome = static function (string ...$instants) use ($shorter): array {
            $service = new CallbackService('shop.Cart');
            $response = (new UnaryHandler(self::registry($service), $shorter, new SteppingClock('2026-11-27 12:00:00', ...$instants)))->handle(new GrpcRequest('shop.Cart', 'AddItem', 'in'));

            return [$response->status->code, $response->message, $service->calls];
        };

        self::assertSame([StatusCode::DeadlineExceeded, '', []], $outcome('2026-11-27 12:00:05'), 'passed before the service was called');
        self::assertSame([StatusCode::DeadlineExceeded, '', ['AddItem']], $outcome('2026-11-27 12:00:04', '2026-11-27 12:00:06'), 'passed while it ran');
        self::assertSame(StatusCode::Ok, $outcome('2026-11-27 12:00:04')[0]);
    }

    /** A client that names no deadline, or one of years, held a worker for as long as the service ran. */
    #[Test]
    #[Group('fail-closed')]
    public function theServiceGetsTheDeadlineOfThePolicy(): void
    {
        $seen = [];
        $service = new CallbackService('shop.Cart', ['Get' => static function (GrpcRequest $request) use (&$seen): GrpcResponse {
            $seen[] = $request->deadline?->format('H:i:s');

            return GrpcResponse::ok();
        }]);
        $now = new \DateTimeImmutable(self::NOW, new \DateTimeZone('UTC'));
        $handler = new UnaryHandler(self::registry($service), clock: new FixedClock(self::NOW), deadlines: new DeadlinePolicy(default: 5.0, longest: 60.0));

        $handler->handle(new GrpcRequest('shop.Cart', 'Get'));
        $handler->handle((new GrpcRequest('shop.Cart', 'Get'))->withDeadline($now->modify('+2 seconds')));
        $handler->handle((new GrpcRequest('shop.Cart', 'Get'))->withDeadline($now->modify('+1 year')));

        self::assertSame(array_map(static fn(int $seconds): string => $now->modify("+{$seconds} seconds")->format('H:i:s'), [5, 2, 60]), $seen);
    }
}
