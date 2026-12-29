<?php

declare(strict_types=1);

/*
 * Instruction lane grpc-unary (KaririCode Specification 4.8.1 §13.4,
 * ADR-009): the work the package adds to each unary call a server
 * answers. Devkit passes the number of passes in $argv[1] and counts the
 * instructions of one steady pass. A pass serves 100 calls, their bodies
 * framed before the passes: each parses the length-prefixed message,
 * builds the request from its :path with four metadata entries, a peer
 * and a grpc-timeout, runs it through an interceptor that checks an API
 * key and a service that decodes and encodes JSON, frames the answer and
 * encodes its status message.
 */

use KaririCode\Grpc\Contract\Interceptor;
use KaririCode\Grpc\Contract\ServiceHandler;
use KaririCode\Grpc\Core\Codec\JsonCodec;
use KaririCode\Grpc\Core\Handler\InterceptorPipeline;
use KaririCode\Grpc\Core\Handler\UnaryHandler;
use KaririCode\Grpc\Core\Message\GrpcRequest;
use KaririCode\Grpc\Core\Message\GrpcResponse;
use KaririCode\Grpc\Core\Message\Metadata;
use KaririCode\Grpc\Core\Message\Status;
use KaririCode\Grpc\Core\Server\MethodDescriptor;
use KaririCode\Grpc\Core\Server\ServiceRegistry;
use KaririCode\Grpc\Core\Wire\MessageFramer;
use KaririCode\Grpc\Core\Wire\StatusMessage;
use KaririCode\Grpc\Core\Wire\Timeout;

require __DIR__ . '/../../vendor/autoload.php';

const LANE_CALLS = 100;

final readonly class LaneApiKey implements Interceptor
{
    public function intercept(GrpcRequest $request, \Closure $next): GrpcResponse
    {
        return hash_equals('lane-key', $request->metadata->get('x-api-key') ?? '') ? $next($request) : GrpcResponse::error(Status::unauthenticated());
    }
}

final readonly class LaneCart implements ServiceHandler
{
    public function __construct(private JsonCodec $codec) {}

    public function serviceName(): string
    {
        return 'shop.Cart';
    }

    public function handle(string $method, GrpcRequest $request): GrpcResponse
    {
        $item = $this->codec->decode($request->message);

        return GrpcResponse::ok($this->codec->encode(['added' => $item['sku'] ?? null, 'quantity' => $item['quantity'] ?? 0, 'total' => 42.5]));
    }
}

$codec = new JsonCodec();
$framer = new MessageFramer();
$registry = new ServiceRegistry();
$registry->register(new LaneCart($codec), new MethodDescriptor('shop.Cart', 'AddItem'));
$handler = new UnaryHandler($registry, (new InterceptorPipeline())->with(new LaneApiKey()));
$bodies = [];

for ($call = 0; $call < LANE_CALLS; ++$call) {
    $bodies[] = $framer->frame($codec->encode(['sku' => 'SKU-' . $call, 'quantity' => 1 + $call % 5]));
}

// Far ahead: the handler reads the system clock, and a call past its deadline is refused before the work.
$now = new DateTimeImmutable('2126-12-18T12:00:00Z');
$passes = max(1, (int) ($argv[1] ?? 1));
$bytes = 0;

for ($pass = 0; $pass < $passes; ++$pass) {
    $bytes = 0;

    foreach ($bodies as $call => $body) {
        [$frame] = $framer->parse($body) ?? throw new LogicException('an incomplete frame');
        $metadata = new Metadata(['x-api-key' => 'lane-key', 'x-request-id' => 'req-' . $call, 'user-agent' => 'grpc-php/1.0', 'x-tenant' => 'acme']);
        $request = GrpcRequest::fromPath('/shop.Cart/AddItem', $frame->message, $metadata)
            ->withPeer('10.0.0.7')
            ->withDeadline(Timeout::deadline('5S', $now));
        $response = $handler->handle($request);
        $bytes += strlen($framer->frame($response->message)) + strlen(StatusMessage::encode($response->status->message));
    }
}

if ($bytes < LANE_CALLS * 40) {
    fwrite(STDERR, "grpc-unary: a lane total is off\n");
    exit(1);
}
