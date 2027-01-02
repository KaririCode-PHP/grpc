# SPEC-001 — kariricode/grpc Architecture

**Version:** 6.1.0 · **Spec:** KaririCode 4.11.0 · **ARFA:** 1.3, level 1 · **ASVS:** 5.0, level 1
**Date:** 2026-12-28 (first written 2026-03-03)

## 1. Scope

kariricode/grpc is the server layer of gRPC for PHP 8.4: services and their
method descriptors, an interceptor pipeline, a dispatcher for unary calls
that maps every outcome to a gRPC status and enforces deadlines, the wire
rules a transport needs (length-prefixed messages, grpc-timeout,
grpc-message, metadata), client-certificate trust, and the bridge to
kariricode/router. It does not implement HTTP/2, TLS or compression, and it
does not serve streaming calls; a transport (an HTTP/2 server) carries
the calls and uses these types.

Dependencies: `kariricode/contract` ^2.14.1 (the field errors of a
failure), `kariricode/exception` ^3.0 (family bases, code table, `Failure`),
`kariricode/http` ^6.0.1 or ^7.0 (TLS configuration and client certificates) and
`kariricode/router` ^6.0.1, both imported only by `src/Integration`, and
`psr/clock` ^1.0. ext-openssl is suggested for forwarded PEMs.

## 2. Types

| Type | Kind | Role |
|---|---|---|
| `Core\Message\GrpcRequest` | final readonly | service, method, message bytes, metadata, call type, deadline, peer, attributes (§3) |
| `Core\Message\GrpcResponse` | final readonly | message bytes, status, headers, trailers |
| `Core\Message\Metadata` | final readonly | custom metadata, validated (§6) |
| `Core\Message\Status` | final readonly | code, message, details |
| `Contract\ServiceHandler` | interface | one service: name and `handle()` |
| `Contract\Interceptor` | interface | a step around every call |
| `Contract\Codec` | interface | array codec named by content subtype |
| `Core\Codec\JsonCodec` | final readonly | application/grpc+json (§7) |
| `Core\Handler\InterceptorPipeline` | final readonly, `Countable` | interceptors, the first outermost |
| `Core\Handler\UnaryHandler` | final readonly | dispatch of unary calls (§4) |
| `Core\Handler\DeadlinePolicy` | final readonly | the default and the longest deadline of a call (§4) |
| `Core\Server\ServiceRegistry` | final | services and method descriptors by name |
| `Core\Server\MethodDescriptor` | final readonly | service, method, call type |
| `Core\Server\SystemClock` | final readonly, PSR-20 | wall clock in UTC |
| `Core\Wire\MessageFramer` | final readonly | Length-Prefixed-Message (§5) |
| `Core\Wire\MessageFrame` | final readonly | one message and its compressed flag |
| `Core\Wire\Timeout` | final, static | grpc-timeout |
| `Core\Wire\StatusMessage` | final, static | grpc-message percent-encoding |
| `Integration\MutualTlsInterceptor` | final readonly | client-certificate policy (§8) |
| `Integration\ForwardedClientCertificate` | final, static | Envoy x-forwarded-client-cert |
| `Integration\GrpcNormalizer` | final | router `RequestNormalizer` for calls (§9) |
| `Integration\Silently` | final, static, `@internal` | runs an OpenSSL call with warnings turned into return values |
| `Enum\StatusCode` | backed enum | the 17 gRPC statuses, HTTP mapping |
| `Enum\CallType` | backed enum | unary and streaming kinds, router methods |
| `Enum\CompressionAlgorithm` | backed enum | grpc-encoding names |
| `Enum\ProxyCertificateKey` | backed enum | the metadata keys a proxy may write about a certificate (§8) |
| `Exception\GrpcCode` | enum, `ErrorCode` | codes 1900–1999, prefix GRPC (ADR-003) |
| `Exception\GrpcException` | interface | every failure of the package, with `$errorCode` (ADR-008) |
| `Exception\InvalidMessageException` | interface | 1910–1920, the 5.x name (ADR-008) |
| `Exception\FrameException` | interface | 1930–1931, with `$status`, the 5.x name (ADR-008) |
| `Exception\InvalidConfigurationException` | interface | 1940–1945, the 5.x name (ADR-008) |
| `Exception\StatusException` | final, Runtime | 1900, with the `Status` |
| `Exception\InvalidMetadataKeyException` | final, Validation | 1910 |
| `Exception\ReservedMetadataKeyException` | final, Validation | 1911 |
| `Exception\InvalidMetadataValueException` | final, Validation | 1912 |
| `Exception\InvalidServiceNameException` | final, Validation | 1913 |
| `Exception\InvalidMethodNameException` | final, Validation | 1914 |
| `Exception\InvalidPathException` | final, Validation | 1915 |
| `Exception\InvalidPeerException` | final, Configuration | 1916 |
| `Exception\InvalidTimeoutException` | final, Validation | 1917 |
| `Exception\MalformedJsonException` | final, Validation | 1918 |
| `Exception\JsonNotAnObjectException` | final, Validation | 1919 |
| `Exception\UnencodableJsonException` | final, Configuration | 1920 |
| `Exception\MessageTooLargeException` | final, Protocol | 1930, with the `StatusCode` |
| `Exception\InvalidCompressedFlagException` | final, Protocol | 1931, with the `StatusCode` |
| `Exception\InvalidLimitException` | final, Configuration | 1940 |
| `Exception\InvalidDescriptorServiceException` | final, Configuration | 1941 |
| `Exception\InvalidDescriptorMethodException` | final, Configuration | 1942 |
| `Exception\DuplicateServiceException` | final, Configuration | 1943 |
| `Exception\DuplicateMethodException` | final, Configuration | 1944 |
| `Exception\ForeignMethodException` | final, Configuration | 1945 |
| `Exception\UnsupportedRequestException` | final, Configuration | 1950 |

## 3. Calls

A transport builds a `GrpcRequest` from the :path (`fromPath()`), the
message bytes it de-framed, the custom metadata, the deadline
(`Timeout::deadline()` of grpc-timeout) and the peer's IP address. Service
names are dot-separated identifiers, method names one identifier; the peer
is an IP address without port or empty (1916, a Configuration failure of
the transport that sets it; ADR-008). Attributes hold server-side values
and never come from the client. A handler decodes the message with its
protobuf classes or `JsonCodec` and answers with `GrpcResponse::ok()` or
`GrpcResponse::error(Status)` (ADR-002).

## 4. Dispatch

`UnaryHandler::handle()`:

| Situation | Status |
|---|---|
| deadline already passed | DEADLINE_EXCEEDED; nothing runs |
| unknown service | UNIMPLEMENTED "Unknown service" |
| described service, undeclared method | UNIMPLEMENTED "Unknown method" |
| method declared as streaming | UNIMPLEMENTED |
| `StatusException` from a service or interceptor | its status |
| any other exception | `Status::of(Failure::of($e))`: the code of its kariricode/exception category (ADR-007); a fault of the server is INTERNAL with a generic message and goes to the reporter |
| an exception whose own `clientMessage()` throws | INTERNAL with the generic message; both exceptions go to the reporter |
| deadline passed while the call ran | DEADLINE_EXCEEDED; the answer is dropped |
| otherwise | the service's response |

Interceptors run in order, the first outermost; one may answer without
calling `$next` (ADR-001).

The deadline of a call is the one of its request, or the `default` of the
handler's `DeadlinePolicy` when it has none, and never later than its
`longest`; the seconds are finite and above 0 (1940). The interceptors and the
service get the request with that deadline. One that an interceptor sets is
checked as well, before the service is called and when it returns.
`Timeout` adds to the timestamp, so a change of summer time moves no deadline.

## 5. Length-prefixed messages

`MessageFramer::frame()` writes flag 0, the length as 4 bytes big-endian and
the message. `parse()` returns the first message and the bytes used, or null
while it is incomplete; a declared length above `maxMessageSize` (4 MiB) is
RESOURCE_EXHAUSTED (1930) before the message arrives, a flag other than 0 or
1 INTERNAL (1931). A compressed message keeps its flag for the transport to
decompress (ADR-006).

## 6. Metadata, timeouts and status messages

Metadata keys are lower-cased, made of 0-9, a-z, "_", "-" and "." (1910),
and never start with "grpc-" (1911). Values of keys ending in "-bin" are any
bytes; other values are space and printable ASCII (1912). grpc-timeout is
one to eight digits and H, M, S, m, u or n (1917); nanoseconds round up to a
microsecond. `StatusMessage::encode()` percent-encodes every byte outside
space–tilde and "%"; `decode()` leaves malformed escapes as they are.

## 7. JSON codec

`JsonCodec` decodes one JSON object (1919 otherwise; 1918 for malformed
JSON, nesting deeper than 511 objects included) and encodes with Unicode and
slashes unescaped and zero fractions kept (1920 for invalid UTF-8, INF or
NAN, a Configuration failure of the code that built the message, which
`UnaryHandler` answers `INTERNAL` and reports; ADR-008). An empty message
decodes to an empty array, and an empty array encodes to `{}`; inside a message
an empty array stays `[]` (ADR-002).

## 8. Client certificates

`MutualTlsInterceptor` takes the certificate from the transport's
`PEER_CERTIFICATE` attribute, or from a trusted proxy's metadata (Envoy
x-forwarded-client-cert with one element, or x-ssl-client-* with
x-ssl-client-verify: SUCCESS; both formats at once, or two values of one
key, refuse the call); for any other request it removes that metadata. With
`$proxyKeys`, a list of `ProxyCertificateKey`, a trusted proxy's metadata counts
only under those keys, and all others are removed before anything is read. It
refuses an expired or not-yet-valid certificate and an unpinned one when pins
are set (UNAUTHENTICATED), a DN outside the allowed list (PERMISSION_DENIED),
and a missing certificate when one is required (UNAUTHENTICATED). The DN has the
form of RFC 4514, the most specific attribute first, whether it comes from the
forwarded PEM or from the proxy's text; the allowed list also matches the order
of the certificate, which `ClientCertificate::fromOpenSslCertificate()` gives. A pin
is a SHA-256 digest; with kariricode/http 7 the fingerprint of x-ssl-client-* metadata
is computed from x-ssl-client-cert and from nothing else. Handlers read the accepted
certificate from `CLIENT_CERTIFICATE` (ADR-005).

## 9. Router integration

`GrpcNormalizer::normalize($request)` returns
`NormalizedRequest($request->callType->routerMethod(), $request->path(),
$request)`, so routes registered for UNARY, SERVER_STREAM, CLIENT_STREAM or
BIDI_STREAM match calls by :path. Anything other than a `GrpcRequest` is
refused (1950, a Configuration failure: the router asks `canNormalize()`
first; ADR-008).

## 10. ARFA 1.3

| Principle | Where |
|---|---|
| P1 immutable state | requests, responses, metadata, statuses, descriptors, the pipeline |
| P2 reactive flow | bytes → frame → request → interceptors → service → response |
| P4 protocol agnosticism | `GrpcNormalizer` keeps the router free of gRPC types; codecs stay outside the dispatch |
| P5 observability | codes in every exception (1900–1999); statuses on the wire; the error reporter |
