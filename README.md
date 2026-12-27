# KaririCode gRPC

[![CI](https://github.com/KaririCode-PHP/grpc/actions/workflows/ci.yml/badge.svg)](https://github.com/KaririCode-PHP/grpc/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/kariricode/grpc)](https://packagist.org/packages/kariricode/grpc)
[![PHP](https://img.shields.io/badge/PHP-%5E8.4-777BB4)](composer.json)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)
[![ARFA](https://img.shields.io/badge/ARFA-1.3%20level%201-blue)](#conformance)
[![ASVS](https://img.shields.io/badge/ASVS-5.0%20level%201-blue)](SECURITY.md)
[![Spec](https://img.shields.io/badge/Spec-4.8.1-blue)](https://github.com/KaririCode-PHP/specification/releases/tag/v4.8.1)

gRPC server layer: services, interceptors, deadlines, status mapping, message framing and client-certificate trust.

A dispatcher maps every outcome to a gRPC status and enforces deadlines; the
package also holds the wire rules a transport needs (length-prefixed messages,
`grpc-timeout`, `grpc-message`, metadata) and the bridge to
[kariricode/router](https://github.com/KaririCode-PHP/router). HTTP/2 itself
belongs to the transport that carries the calls.

## Contents

- [Requirements](#requirements)
- [Installation](#installation)
- [Usage](#usage)
- [Interceptors](#interceptors)
- [In a transport](#in-a-transport)
- [Client certificates (mTLS)](#client-certificates-mtls)
- [Routing](#routing)
- [Limits](#limits)
- [Errors](#errors)
- [Conformance](#conformance)
- [Compatibility](#compatibility)
- [Upgrading](#upgrading)
- [Development](#development)
- [Documentation](#documentation)
- [Security](#security)
- [Contributing](#contributing)
- [Changelog](#changelog)
- [License](#license)

## Requirements

Requires PHP 8.4. ext-openssl is suggested: with it, a PEM forwarded by a
proxy gives the certificate's validity dates.

## Installation

```bash
composer require kariricode/grpc
```

## Usage

```php
// illustrative — $request is the call your HTTP/2 server received
use KaririCode\Grpc\Contract\ServiceHandler;
use KaririCode\Grpc\Core\Codec\JsonCodec;
use KaririCode\Grpc\Core\Handler\UnaryHandler;
use KaririCode\Grpc\Core\Message\GrpcRequest;
use KaririCode\Grpc\Core\Message\GrpcResponse;
use KaririCode\Grpc\Core\Message\Status;
use KaririCode\Grpc\Core\Server\MethodDescriptor;
use KaririCode\Grpc\Core\Server\ServiceRegistry;

final class CartService implements ServiceHandler
{
    public function serviceName(): string
    {
        return 'shop.Cart';
    }

    public function handle(string $method, GrpcRequest $request): GrpcResponse
    {
        $codec = new JsonCodec();
        $item = $codec->decode($request->message);   // or: (new AddItemRequest())->mergeFromString($request->message)

        return ($item['quantity'] ?? 0) > 0
            ? GrpcResponse::ok($codec->encode(['added' => $item['sku']]))
            : GrpcResponse::error(Status::invalidArgument('quantity must be positive'));
    }
}

$registry = new ServiceRegistry();
$registry->register(new CartService(), new MethodDescriptor('shop.Cart', 'AddItem'));

$handler = new UnaryHandler($registry, onError: static fn(\Throwable $e, GrpcRequest $r) => $logger->error($e->getMessage(), ['path' => $r->path()]));
$response = $handler->handle($request);
```

The message is the bytes the client sent; protobuf services decode them
with the classes protoc generates. An unknown service or undeclared method
gets UNIMPLEMENTED, a passed deadline DEADLINE_EXCEEDED, and an exception
the status of its category (see [Errors](#errors)): a fault of the server is
INTERNAL with a generic message, and the exception goes to `onError`, never
to the client. To end a call from deep inside,
throw `StatusException::failed(Status::notFound('No such cart'))`.

## Interceptors

```php
// illustrative — $key and $registry come from your server setup
use KaririCode\Grpc\Contract\Interceptor;
use KaririCode\Grpc\Core\Handler\InterceptorPipeline;
use KaririCode\Grpc\Core\Handler\UnaryHandler;
use KaririCode\Grpc\Core\Message\GrpcRequest;
use KaririCode\Grpc\Core\Message\GrpcResponse;
use KaririCode\Grpc\Core\Message\Status;

final class RequireApiKey implements Interceptor
{
    public function __construct(private readonly string $key) {}

    public function intercept(GrpcRequest $request, \Closure $next): GrpcResponse
    {
        return hash_equals($this->key, $request->metadata->get('x-api-key') ?? '')
            ? $next($request)
            : GrpcResponse::error(Status::unauthenticated());
    }
}

$pipeline = (new InterceptorPipeline())->with(new RequireApiKey($key));   // the first is the outermost
$handler = new UnaryHandler($registry, $pipeline);
```

## In a transport

```php
// illustrative — $body is the HTTP/2 request body your server read
use KaririCode\Grpc\Core\Message\Metadata;
use KaririCode\Grpc\Core\Wire\MessageFramer;
use KaririCode\Grpc\Core\Wire\StatusMessage;
use KaririCode\Grpc\Core\Wire\Timeout;

$framer = new MessageFramer();                         // 4 MiB receive limit, checked from the prefix
[$frame] = $framer->parse($body) ?? throw new \UnderflowException('incomplete message');
$request = GrpcRequest::fromPath($headers[':path'], $frame->message, new Metadata($customHeaders))
    ->withPeer($remoteIp);

if (isset($headers['grpc-timeout'])) {
    $request = $request->withDeadline(Timeout::deadline($headers['grpc-timeout'], $clock->now()));
}

$response = $handler->handle($request);
$body = $framer->frame($response->message);
$trailers = ['grpc-status' => (string) $response->status->code->value, 'grpc-message' => StatusMessage::encode($response->status->message)];
```

`Metadata` refuses keys outside 0-9, a-z, `_`, `-`, `.`, keys that start
with `grpc-`, and control characters in ASCII values, so no value can split
the headers or forge `grpc-status`.

## Client certificates (mTLS)

```php
// illustrative — needs your certificate, key and CA files
use KaririCode\Grpc\Integration\MutualTlsInterceptor;
use KaririCode\Http\Core\Security\TlsConfiguration;

$tls = TlsConfiguration::mutual($cert, $key, $ca)
    ->withTrustedProxies(['10.0.0.0/8'])                // Envoy or nginx in front
    ->withAllowedDns(['CN=billing,O=Acme']);
$pipeline = (new InterceptorPipeline())->with(new MutualTlsInterceptor($tls));

// in a handler
$request->attribute(MutualTlsInterceptor::CLIENT_CERTIFICATE)?->commonName();
```

The certificate counts only when the transport verified it (the
`PEER_CERTIFICATE` attribute) or when a trusted proxy forwards it; from
anyone else, the proxy metadata is removed.

## Routing

```php
// illustrative — $request is the call your HTTP/2 server received
use KaririCode\Grpc\Enum\CallType;
use KaririCode\Grpc\Integration\GrpcNormalizer;
use KaririCode\Router\Core\RouteRegistry;

$routes = (new RouteRegistry())->route([CallType::Unary->routerMethod()], '/shop.Cart/AddItem', 'cart.add');
$normalized = (new GrpcNormalizer())->normalize($request);
$match = $routes->match($normalized->method, $normalized->uri);
```

## Limits

- Only unary calls are served: streaming calls are described (call types, descriptors, routing) but not served ([ADR-001](docs/adr/ADR-001-dispatch-and-interceptors.md)).
- Messages are bytes: a handler decodes them with its generated protobuf classes. The only codec is JSON (application/grpc+json); there is no schema-less protobuf codec, because without a schema a decoder would have to guess ([ADR-002](docs/adr/ADR-002-message-model-and-codecs.md)).
- There is no HTTP/2 server here: the package takes the request your server read and gives back the response to write.
- Client certificates are trusted only from the proxies you list; a client that reaches the server directly cannot claim one ([ADR-005](docs/adr/ADR-005-client-certificate-trust.md)).

## Errors

Each code of block 1900–1999 (prefix `GRPC`) has its own final class,
built only by its named constructors ([ADR-008](docs/adr/ADR-008-one-class-per-failure.md)).
Every one implements `GrpcException`, which declares `$errorCode`; the
interfaces `InvalidMessageException` (1910–1920), `FrameException` (1930,
1931, with `$status`) and `InvalidConfigurationException` (1940–1945) keep
the names of the 5.x classes, so a `catch` of them keeps working.

| Code | Exception | Interface | Family | Named constructors |
|---|---|---|---|---|
| 1900 | `StatusException` | — | Runtime, with the `Status` the client receives | `failed()` |
| 1910 | `InvalidMetadataKeyException` | `InvalidMessageException` | Validation | `malformed()` |
| 1911 | `ReservedMetadataKeyException` | `InvalidMessageException` | Validation | `grpcPrefix()` |
| 1912 | `InvalidMetadataValueException` | `InvalidMessageException` | Validation | `notPrintableAscii()` |
| 1913 | `InvalidServiceNameException` | `InvalidMessageException` | Validation | `malformed()` |
| 1914 | `InvalidMethodNameException` | `InvalidMessageException` | Validation | `malformed()` |
| 1915 | `InvalidPathException` | `InvalidMessageException` | Validation | `malformed()` |
| 1916 | `InvalidPeerException` | `InvalidMessageException` | Configuration | `notAnAddress()` |
| 1917 | `InvalidTimeoutException` | `InvalidMessageException` | Validation | `malformed()` |
| 1918 | `MalformedJsonException` | `InvalidMessageException` | Validation | `inMessage()` |
| 1919 | `JsonNotAnObjectException` | `InvalidMessageException` | Validation | `inMessage()` |
| 1920 | `UnencodableJsonException` | `InvalidMessageException` | Configuration | `forMessage()` |
| 1930 | `MessageTooLargeException` | `FrameException` | Protocol, with the `StatusCode` to answer | `aboveLimit()` |
| 1931 | `InvalidCompressedFlagException` | `FrameException` | Protocol, with the `StatusCode` to answer | `notZeroOrOne()` |
| 1940 | `InvalidLimitException` | `InvalidConfigurationException` | Configuration | `belowOne()` |
| 1941 | `InvalidDescriptorServiceException` | `InvalidConfigurationException` | Configuration | `malformed()` |
| 1942 | `InvalidDescriptorMethodException` | `InvalidConfigurationException` | Configuration | `malformed()` |
| 1943 | `DuplicateServiceException` | `InvalidConfigurationException` | Configuration | `registered()` |
| 1944 | `DuplicateMethodException` | `InvalidConfigurationException` | Configuration | `describedTwice()` |
| 1945 | `ForeignMethodException` | `InvalidConfigurationException` | Configuration | `ofAnotherService()` |
| 1950 | `UnsupportedRequestException` | — | Configuration | `notAGrpcRequest()` |

Messages name the rule that failed and never repeat a value the client sent;
the names of the application's own services, methods and limits are quoted,
and are typed data too (`$service`, `$method`, `$path`, `$limit`).

An exception a service throws, other than `StatusException`, gets the status
of its kariricode/exception category, as
[Specification ADR-001](https://github.com/KaririCode-PHP/specification/blob/main/adr/ADR-001-protocol-agnostic-error-model.md)
sets ([ADR-007](docs/adr/ADR-007-status-from-the-failure-model.md)):

| Category | Status |
|---|---|
| Validation, Protocol | `INVALID_ARGUMENT` |
| NotFound | `NOT_FOUND` |
| Unauthenticated | `UNAUTHENTICATED` |
| PermissionDenied | `PERMISSION_DENIED` |
| Conflict | `ABORTED` |
| ResourceExhausted | `RESOURCE_EXHAUSTED`, with a `RetryInfo` detail when the delay is known |
| DeadlineExceeded | `DEADLINE_EXCEEDED` |
| Runtime | `UNAVAILABLE` |
| Configuration, ContainerFailure, any other Throwable | `INTERNAL`, generic message, reported to `onError` |

`Status::of(Failure::invalid($validationResult))` answers a validation
result with one `FieldViolation` detail per field error.

## Conformance

This revision declares KaririCode Specification 4.8.1, ARFA 1.3 level 1 and ASVS 5.0 level 1 (`composer.json`, `extra.kariricode`). Its quality record, measured on the CI run of the revision, is [QD-V480-COMPLIANCE](docs/quality/QD-V480-COMPLIANCE.md); the records of earlier versions stay in [docs/quality](docs/quality).

| Standard | Declared in `composer.json` |
|---|---|
| KaririCode Specification | 4.8.1 |
| ARFA | 1.3, level 1 |
| OWASP ASVS | 5.0, level 1 |
| Error codes | GRPC 1900–1999 |

The ASVS 5.0 requirements, one by one, with the tests behind them:
[SECURITY.md](SECURITY.md#asvs-50-requirement-map).

## Compatibility

The 50 public types tagged `@api` are covered: within 6.x, a release does not remove or rename a type, a public method, a public property, a constant or an enum case, and does not change a signature in a way that breaks a caller (KaririCode Specification 4.8 §32.3). Message texts, performance and cache or serialized formats are not part of the promise.

## Upgrading

### From 5.x

6.0.0 gives each failure its own final class (ADR-008). The codes keep
their values; the requirement moves to kariricode/http and
kariricode/router 6.0.1.

| 5.x | 6.0 |
|---|---|
| `InvalidMessageException::invalidMetadataKey()`, `reservedMetadataKey()`, `invalidMetadataValue()` | `InvalidMetadataKeyException::malformed()`, `ReservedMetadataKeyException::grpcPrefix()`, `InvalidMetadataValueException::notPrintableAscii()` |
| `InvalidMessageException::invalidServiceName()`, `invalidMethodName()`, `invalidPath()`, `invalidPeer()`, `invalidTimeout()` | `InvalidServiceNameException::malformed()`, `InvalidMethodNameException::malformed()`, `InvalidPathException::malformed()`, `InvalidPeerException::notAnAddress()`, `InvalidTimeoutException::malformed()` |
| `InvalidMessageException::malformedJson()`, `jsonNotAnObject()`, `unencodableJson()` | `MalformedJsonException::inMessage()`, `JsonNotAnObjectException::inMessage()`, `UnencodableJsonException::forMessage()` |
| `FrameException::messageTooLarge()`, `invalidCompressedFlag()` | `MessageTooLargeException::aboveLimit()`, `InvalidCompressedFlagException::notZeroOrOne()` |
| `InvalidConfigurationException::nonPositiveLimit($name)` | `InvalidLimitException::belowOne($limit)` |
| `InvalidConfigurationException::invalidDescriptorService()`, `invalidDescriptorMethod()` | `InvalidDescriptorServiceException::malformed()`, `InvalidDescriptorMethodException::malformed()` |
| `InvalidConfigurationException::duplicateService()`, `duplicateMethod()`, `foreignMethod()` | `DuplicateServiceException::registered()`, `DuplicateMethodException::describedTwice()`, `ForeignMethodException::ofAnotherService()` |
| `StatusException::failed()`, `UnsupportedRequestException::notAGrpcRequest()` | unchanged |

- `InvalidMessageException`, `FrameException` and
  `InvalidConfigurationException` are interfaces now: a `catch` of them
  keeps working, and `$e->status` of a `FrameException` too.
- A peer of the wrong form (1916), a message JSON cannot encode (1920) and
  `GrpcNormalizer` given another request (1950) are Configuration failures,
  no longer Validation ones: `UnaryHandler` answers them `INTERNAL` and
  reports them to `onError`, and a `catch` of `Validation` no longer takes
  them.

## Development

```bash
composer install
kcode init          # KaririCode Devkit 1.14.0: installs the pinned toolchain into .kcode/
composer check      # style, PHPStan (max), Psalm (1), complexity, tests, mutation
composer security   # composer audit (runtime and toolchain), secret scan
composer perf-cachegrind   # the grpc-unary lane against its baseline (Valgrind; ADR-009)
```

## Documentation

| Document | Topic |
|---|---|
| [SPEC-001](docs/spec/SPEC-001-grpc-architecture.md) | architecture and behaviour |
| [ADR-001](docs/adr/ADR-001-dispatch-and-interceptors.md) | dispatch, interceptors, deadlines, statuses |
| [ADR-002](docs/adr/ADR-002-message-model-and-codecs.md) | message bytes and codecs |
| [ADR-003](docs/adr/ADR-003-exception-families-and-code-block.md) | exception families, codes 1900–1999 |
| [ADR-004](docs/adr/ADR-004-toolchain-through-kcode.md) | quality gates |
| [ADR-005](docs/adr/ADR-005-client-certificate-trust.md) | client-certificate trust |
| [ADR-006](docs/adr/ADR-006-wire-format.md) | framing, timeouts, status messages, metadata |
| [ADR-007](docs/adr/ADR-007-status-from-the-failure-model.md) | the status of an exception from the failure model |
| [ADR-008](docs/adr/ADR-008-one-class-per-failure.md) | one final class per failure |
| [ADR-009](docs/adr/ADR-009-the-unary-lane.md) | an instruction lane for a unary call |
| [QD-V480-COMPLIANCE](docs/quality/QD-V480-COMPLIANCE.md) | the gates of Specification 4.8.1, measured |
| [QD-V460-COMPLIANCE](docs/quality/QD-V460-COMPLIANCE.md) | the gates of Specification 4.6.0, measured |
| [Quality report](docs/quality/QD-V433-COMPLIANCE.md) | Spec V4.3.3 gates and deviations |
| [Security policy](SECURITY.md) | reporting, threat model |

## Security

Report a vulnerability privately, as [SECURITY.md](SECURITY.md) describes;
please do not open a public issue.

## Contributing

See [CONTRIBUTING.md](CONTRIBUTING.md) for the setup and the code rules.
Questions and bug reports go to
[GitHub issues](https://github.com/KaririCode-PHP/grpc/issues); pull requests
must pass `composer check`.

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## License

[MIT](https://github.com/KaririCode-PHP/devkit/blob/main/LICENSE) © Walmir Silva / KaririCode Framework
