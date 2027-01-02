# KaririCode gRPC

[![CI](https://github.com/KaririCode-PHP/grpc/actions/workflows/ci.yml/badge.svg)](https://github.com/KaririCode-PHP/grpc/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/kariricode/grpc)](https://packagist.org/packages/kariricode/grpc)
[![PHP](https://img.shields.io/badge/PHP-%5E8.4-777BB4)](composer.json)
[![License](https://img.shields.io/badge/license-MIT-green)](LICENSE)
[![ARFA](https://img.shields.io/badge/ARFA-1.3%20level%201-blue)](#conformance)
[![ASVS](https://img.shields.io/badge/ASVS-5.0%20level%201-blue)](SECURITY.md)
[![Spec](https://img.shields.io/badge/Spec-4.11.0-blue)](https://github.com/KaririCode-PHP/specification/releases/tag/v4.11.0)

gRPC server layer: services, interceptors, deadlines, status mapping, message framing and client-certificate trust.

A gRPC call needs more than its method: a status for every outcome, a deadline
the client chose, metadata, authentication and message framing. This library
does that part in PHP, so a service receives the bytes of a message and
returns the bytes of the answer. With it you build internal APIs between
microservices, a gRPC front for code you already have, or a service that
identifies its callers by client certificate, and you test all of them
without a network.

It serves unary calls, in plain PHP and with no framework. It is not an
HTTP/2 server: the server or runtime that reads the call from the network
hands it over and writes the answer ([In a transport](#in-a-transport)).

## Contents

- [Overview](#overview)
- [Features](#features)
- [Requirements](#requirements)
- [Installation](#installation)
- [Usage](#usage)
- [Deadlines](#deadlines)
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

## Overview

A service is one class that knows its name and handles its methods. You
register it, with a descriptor for each method, and pass each call to
`UnaryHandler`. The handler finds the service, runs the interceptors around
it, and always gives back a response: an unknown method, a late call, a
refused certificate and an exception all become a gRPC status.

| You want to … | Use | See |
|---|---|---|
| answer unary calls, in protobuf or JSON | a service, the registry and the handler | [Usage](#usage) |
| add authentication, logging or metrics to every call a service receives | an interceptor | [Interceptors](#interceptors) |
| connect the services to your HTTP/2 server | the framer and the header readers | [In a transport](#in-a-transport) |
| identify the calling service by its certificate | the mutual TLS interceptor, directly or behind Envoy or nginx | [Client certificates](#client-certificates-mtls) |
| keep gRPC methods and HTTP routes in one route table | the kariricode/router bridge | [Routing](#routing) |
| return field errors or a retry delay | exceptions of the kariricode/exception families | [Errors](#errors) |

What stays outside: HTTP/2, TLS and decompression are the transport's work;
the protobuf classes come from `protoc`; authorization rules and rate limits
are the application's.
[kariricode/authenticator](https://github.com/KaririCode-PHP/authenticator)
has an interceptor that verifies credentials, and
[kariricode/framework](https://github.com/KaririCode-PHP/framework) can serve
the methods of a service with its flows; neither is required.

## Features

- **Services and methods.** One registry holds the services. A service
  registered with method descriptors receives only the unary methods it
  declares; without descriptors, it answers unknown methods itself
  ([Usage](#usage),
  [ADR-001](docs/adr/ADR-001-dispatch-and-interceptors.md)).
- **Deadlines.** The client's deadline is checked on a PSR-20 clock before
  the work starts and after it ends, and so is one that an interceptor sets. The
  handler can give a default and a longest deadline ([Deadlines](#deadlines)).
- **Statuses.** The 17 gRPC codes, ready-made statuses for the common ones,
  and one exception that ends a call with the status you choose. Other
  exceptions get the status of their kariricode/exception family, with field
  errors and retry delays as details ([Errors](#errors)).
- **Interceptors.** Steps that run in order around every call a service
  receives; each may change the request, answer in its place or change the response
  ([Interceptors](#interceptors)).
- **Messages.** Raw bytes, for the classes `protoc` generates, or the JSON
  codec of `application/grpc+json`; the `Codec` interface takes another
  format ([ADR-002](docs/adr/ADR-002-message-model-and-codecs.md)).
- **Wire format.** Reads and writes length-prefixed messages with a size
  limit, reads `grpc-timeout` and `grpc-encoding`, encodes `grpc-message`,
  and checks custom metadata, so a value cannot split the headers
  ([In a transport](#in-a-transport),
  [ADR-006](docs/adr/ADR-006-wire-format.md)).
- **Client certificates.** Applies kariricode/http's TLS policy: required or
  optional certificate, allowed subjects, pinned fingerprints and trusted
  proxies. The certificate comes from your transport, from Envoy's
  `x-forwarded-client-cert`, or from the `x-ssl-client-*` headers of a proxy
  such as nginx ([Client certificates](#client-certificates-mtls),
  [ADR-005](docs/adr/ADR-005-client-certificate-trust.md)).
- **Routing.** kariricode/router matches a call by its path and its kind,
  streaming kinds included ([Routing](#routing)).
- **Typed errors.** One exception class and one stable code per broken rule
  ([Errors](#errors)).

## Requirements

- PHP ^8.4
- `kariricode/contract`, `kariricode/exception`, `kariricode/http`,
  `kariricode/router` and `psr/clock`, which Composer installs
- ext-openssl, optional: with it, the PEM that Envoy forwards in
  `x-forwarded-client-cert` gives the certificate's validity dates, and the one in
  `x-ssl-client-cert` its fingerprint
- to serve calls over the network, an HTTP/2 server that can send trailers

## Installation

```bash
composer require kariricode/grpc
```

## Usage

A service with one method, and two calls to it. No server is needed: the
request is built by hand, as a test would.

```php
<?php

declare(strict_types=1);

require 'vendor/autoload.php';

use KaririCode\Grpc\Contract\ServiceHandler;
use KaririCode\Grpc\Core\Codec\JsonCodec;
use KaririCode\Grpc\Core\Handler\UnaryHandler;
use KaririCode\Grpc\Core\Message\GrpcRequest;
use KaririCode\Grpc\Core\Message\GrpcResponse;
use KaririCode\Grpc\Core\Message\Status;
use KaririCode\Grpc\Core\Server\MethodDescriptor;
use KaririCode\Grpc\Core\Server\ServiceRegistry;
use KaririCode\Grpc\Enum\StatusCode;

final class CartService implements ServiceHandler
{
    public function serviceName(): string
    {
        return 'shop.Cart';
    }

    public function handle(string $method, GrpcRequest $request): GrpcResponse
    {
        $codec = new JsonCodec();
        $item = $codec->decode($request->message);   // protobuf: $item = new AddItemRequest(); $item->mergeFromString($request->message);

        return ($item['quantity'] ?? 0) > 0
            ? GrpcResponse::ok($codec->encode(['added' => $item['sku']]))
            : GrpcResponse::error(Status::invalidArgument('quantity must be positive'));
    }
}

$registry = new ServiceRegistry();
$registry->register(new CartService(), new MethodDescriptor('shop.Cart', 'AddItem'));

$handler = new UnaryHandler($registry, onError: static fn(\Throwable $e, GrpcRequest $r) => error_log($r->path() . ': ' . $e->getMessage()));

$added = $handler->handle(GrpcRequest::fromPath('/shop.Cart/AddItem', '{"sku":"A-1","quantity":2}'));
$refused = $handler->handle(GrpcRequest::fromPath('/shop.Cart/AddItem', '{"sku":"A-1","quantity":0}'));

assert($added->isOk() && $added->message === '{"added":"A-1"}');
assert($refused->status->code === StatusCode::InvalidArgument);
echo $added->message, PHP_EOL;   // {"added":"A-1"}
```

The message is the bytes the client sent; protobuf services decode them
with the classes protoc generates. An unknown service or undeclared method
gets UNIMPLEMENTED, a passed deadline DEADLINE_EXCEEDED, and an exception
the status of its category (see [Errors](#errors)). An exception that is not the
client's fault goes to `onError`, and its text never reaches the client; without
`onError`, nothing records it. A `StatusException` is the service's own answer
and is not reported, whatever its status. To end a call from deep inside, throw
`StatusException::failed(Status::notFound('No such cart'))`.

## Deadlines

A client that sends no `grpc-timeout`, or one of years, holds a worker for as long
as the service runs. `DeadlinePolicy` gives such calls a deadline:

```php
// illustrative — $registry comes from your server setup
use KaririCode\Grpc\Core\Handler\DeadlinePolicy;
use KaririCode\Grpc\Core\Handler\UnaryHandler;

$handler = new UnaryHandler($registry, deadlines: new DeadlinePolicy(default: 5.0, longest: 60.0));
```

The times are seconds. The service and the interceptors read the deadline from
`$request->deadline`; the handler does not interrupt them ([Limits](#limits)).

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

A call that no service receives never reaches an interceptor: one whose
deadline has passed, an unknown service, an undeclared method or a streaming
method. Count those from the response of `UnaryHandler::handle()`. An
exception of the service passes through the interceptors before it becomes a
status, so one that measures calls uses `try` and `finally`.

## In a transport

```php
// illustrative — $body is the HTTP/2 request body your server read
use KaririCode\Grpc\Core\Message\GrpcRequest;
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

This code runs before the handler, so the transport answers what it refuses:
a `FrameException` carries its status code in `$status`, and
`Status::of(Failure::of($e))`, with `KaririCode\Exception\Failure`, gives the
status of any other exception.
When `$frame->compressed` is true, the transport decompresses the message
with the algorithm `grpc-encoding` names, under a size limit of its own: the
limit of the framer counts the compressed bytes.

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

- What a listed proxy neither writes nor removes is the client's own words. Name the
  keys that your proxy writes, and the interceptor removes all others before it
  reads anything; the proxy then has to write or remove only these, on every
  request ([ADR-005](docs/adr/ADR-005-client-certificate-trust.md)):

  ```php
  // illustrative — $tls is the configuration above
  use KaririCode\Grpc\Enum\ProxyCertificateKey;
  use KaririCode\Grpc\Integration\MutualTlsInterceptor;

  $envoy = new MutualTlsInterceptor($tls, proxyKeys: [ProxyCertificateKey::Envoy]);
  $nginx = new MutualTlsInterceptor($tls, proxyKeys: [ProxyCertificateKey::Verify, ProxyCertificateKey::Subject, ProxyCertificateKey::Certificate]);
  ```

- Without `proxyKeys` both formats are read, so the proxy has to write or remove
  every key of both: `x-forwarded-client-cert`, `x-ssl-client-verify`, `-dn`,
  `-issuer`, `-serial`, `-sha256`, `-fingerprint`, `-cert`, `-notbefore` and
  `-notafter`, `x-client-dn` and `x-client-issuer-dn`.
- When a listed proxy forwards the certificate, metadata that names more than one
  is refused with `UNAUTHENTICATED`: `x-forwarded-client-cert` beside any other
  key of this list, two values of one key, several elements in
  `x-forwarded-client-cert`, or two subjects, hashes or certificates in its one
  element.
- The validity period is checked when the dates are known: they come from the PEM
  in `x-forwarded-client-cert`, or from `x-ssl-client-notbefore` and
  `x-ssl-client-notafter`. A proxy that forwards none must refuse expired
  certificates itself.
- To pin certificates, give `withTrustedFingerprints()` their SHA-256 digests, 64
  hexadecimal digits with or without colons; kariricode/http 7 refuses any other
  value (1769). A proxy that writes `x-ssl-client-*` then has to forward the
  certificate in `x-ssl-client-cert` (nginx `$ssl_client_escaped_cert`), and
  ext-openssl has to be there: kariricode/http 7 computes the fingerprint and reads
  none from `x-ssl-client-sha256` or `-fingerprint`, so without the certificate the
  call is refused. Envoy's `Hash` is a SHA-256 digest and is compared as it is.
- `withAllowedDns()` compares the whole subject as text, in the form of RFC 4514:
  the most specific attribute first and a comma without a space between two, such
  as `CN=billing,O=Acme`. A subject read from a forwarded PEM gets that form; one
  that the proxy sends as text stays as it is, so set the proxy to that form
  (nginx `$ssl_client_s_dn`, HAProxy `ssl_c_s_dn(,,rfc2253)`). When the PEM is
  known, an entry in the order of the certificate, `O=Acme,CN=billing`, matches
  too.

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
- A deadline does not interrupt a running method: the handler checks it before and after. A method that runs long reads `$request->deadline` and stops itself ([ADR-001](docs/adr/ADR-001-dispatch-and-interceptors.md)).
- Without a `DeadlinePolicy` a call without `grpc-timeout` has no deadline. The package does not learn that a client cancelled or went away: the transport ends such calls ([Deadlines](#deadlines)).
- Messages are bytes: a handler decodes them with its generated protobuf classes. The only codec is JSON (application/grpc+json); there is no schema-less protobuf codec, because without a schema a decoder would have to guess ([ADR-002](docs/adr/ADR-002-message-model-and-codecs.md)).
- `JsonCodec` writes an empty message as `{}`, but an empty array inside a message as `[]`, because PHP has one empty array for lists and objects. A field that must be an empty object takes `new \stdClass()` ([ADR-002](docs/adr/ADR-002-message-model-and-codecs.md)).
- There is no HTTP/2 server here: the package takes the request your server read and gives back the response to write.
- Status details (field errors, retry delay) stay in `Status::$details`: writing them as `grpc-status-details-bin` needs protobuf and is the transport's step ([ADR-007](docs/adr/ADR-007-status-from-the-failure-model.md)).
- The server reflection and health-checking services of gRPC are not included, and there is no gRPC client.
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
| 1940 | `InvalidLimitException` | `InvalidConfigurationException` | Configuration | `belowOne()`, `notAPositiveTime()` |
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
| DeadlineExceeded | `DEADLINE_EXCEEDED`, reported to `onError` |
| Runtime | `UNAVAILABLE`, generic message, reported to `onError` |
| Configuration, ContainerFailure, any other Throwable | `INTERNAL`, generic message, reported to `onError` |

The message of a Validation, Protocol or NotFound exception is sent to the
client, so write it for the client. `Status::of(Failure::invalid($validationResult))` answers a validation
result with one `FieldViolation` detail per field error.

## Conformance

This revision declares KaririCode Specification 4.11.0, ARFA 1.3 level 1 and ASVS 5.0 level 1 (`composer.json`, `extra.kariricode`). Its quality record is [QD-V4110-COMPLIANCE](docs/quality/QD-V4110-COMPLIANCE.md).

| Standard | Declared in `composer.json` |
|---|---|
| KaririCode Specification | 4.11.0 |
| ARFA | 1.3, level 1 |
| OWASP ASVS | 5.0, level 1 |
| Error codes | GRPC 1900–1999 |

The ASVS 5.0 requirements, one by one, with the tests behind them:
[SECURITY.md](SECURITY.md#asvs-50-requirement-map).

## Compatibility

The 51 public types tagged `@api` are covered: within 7.x, a release does not remove or rename a type, a public method, a public property, a constant or an enum case, and does not change a signature in a way that breaks a caller (KaririCode Specification 4.11.0 §32.3). Message texts, performance and cache or serialized formats are not part of the promise.

## Upgrading

### From 6.x

- `JsonCodec::encode([])` gives `{}` instead of `[]`. Remove a special case that wrote
  `{}` by hand, or keep it: both give the same text.
- A subject that the package reads from a forwarded PEM has the most specific
  attribute first, `CN=billing,O=Acme`. `withAllowedDns()` still matches
  `O=Acme,CN=billing`; code that compares `$certificate->subjectDn` itself has to
  change.
- `Integration\Silently` is no part of the API any more.
- Name the keys your proxy writes with `proxyKeys`
  ([Client certificates](#client-certificates-mtls)) and give the handler a
  `DeadlinePolicy` ([Deadlines](#deadlines)). Both are options: without them nothing
  changes.
- kariricode/http 6 and 7 are both accepted. Before you let Composer install 7, pin
  SHA-256 digests only, and have a proxy that writes `x-ssl-client-*` forward the
  certificate ([Client certificates](#client-certificates-mtls)). To stay on 6, add
  `"kariricode/http": "^6.3"` to your own `composer.json`.

### From 6.0

If a proxy forwards the client certificate, look at what it writes before you
update: 6.1.0 refuses a call whose metadata names more than one certificate
([Client certificates](#client-certificates-mtls)).

6.1.0 requires kariricode/exception ^3.0; Composer installs kariricode/http 6.3
and kariricode/router 6.0.3 or later with it. The [changelog](CHANGELOG.md#610--2026-12-28)
says which code has to change.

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

The commands run on [KaririCode Devkit](https://github.com/KaririCode-PHP/devkit):
install once the `kcode` release that `.github/workflows/ci.yml` pins by
version and SHA-256.

```bash
composer install
kcode init          # installs the pinned toolchain into .kcode/
composer check      # style, PHPStan (max), Psalm (1), complexity, tests, mutation
composer security   # composer audit (runtime and toolchain), secret scan, fail-closed tests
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
| [QD-V4110-COMPLIANCE](docs/quality/QD-V4110-COMPLIANCE.md) | the gates of Specification 4.11.0, measured |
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
