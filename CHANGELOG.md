# Changelog

All notable changes to this package are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the package
follows [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Added

- `Core\Handler\DeadlinePolicy`, an option of `UnaryHandler`: the deadline of a call
  that names none, and the longest one a client may ask for (ADR-001).
- `MutualTlsInterceptor` takes `$proxyKeys`, a list of `Enum\ProxyCertificateKey`: the
  keys that the trusted proxies write. All others are removed before anything is read,
  so a proxy no longer has to remove the keys of a format it does not know (ADR-005).
- `Timeout::after()` gives the instant so many seconds after another.

### Changed

- **Breaking:** `Integration\Silently`, a helper that runs one OpenSSL call, is
  `@internal`. Code that used it sets its own error handler.
- `JsonCodec::encode([])` gives `{}`, the message without fields. It gave `[]`, which
  the codec itself refuses. An empty array inside a message stays `[]` (ADR-002).
- A certificate read from a forwarded PEM has its subject and issuer in the form of
  RFC 4514, the most specific attribute first (`CN=billing,O=Acme`), like the text that
  a proxy sends. An allow-list in the order of the certificate still matches (ADR-005).
- `kariricode/http` 7.0 is accepted beside 6.x. With 7.0, `MutualTlsInterceptor` refuses
  more (ADR-005): a pin that is not a SHA-256 digest (`InvalidFingerprintException`,
  1769), and, with pins, a call whose proxy sends `x-ssl-client-sha256` or `-fingerprint`
  without the certificate in `x-ssl-client-cert`. Envoy's `Hash` counts as before.
- With kariricode/http 7.0, a broken answer that its `HttpClient` gets inside a service
  (`UnparsableResponseException`, 1782) ends the call with `UNAVAILABLE` and goes to
  `onError`. With http 6.x the client got `INVALID_ARGUMENT`.

### Fixed

- An exception whose own `clientMessage()` threw left `UnaryHandler::handle()` as that
  second exception. Both go to `onError` and the call ends with `INTERNAL`.
- A deadline that an interceptor sets is checked before the service is called and when
  it returns.
- `Timeout::deadline()` was an hour late when the given time is in a zone with summer
  time and the deadline crosses its end.
- A quoted value of `x-forwarded-client-cert` above 8,188 bytes, such as a `Chain` of
  four RSA-4096 certificates, was refused as malformed.

### Documentation

- SECURITY.md names the residual risk of each threat.
- SECURITY.md has a section on the supply chain: the runtime dependencies, the locks and
  what CI and a release check.

## [6.1.0] — 2026-12-28

### Security

- `MutualTlsInterceptor` refuses a call from a trusted proxy whose metadata does
  not say clearly which client certificate was verified: two values of one of
  the twelve keys it reads, `x-forwarded-client-cert` together with any of the
  other eleven, or two subjects, hashes or certificates in one element. The
  answer is `UNAUTHENTICATED`, and `ForwardedClientCertificate::elements()`
  gives `null` for a header with such an element. Before you update, let your
  proxy write one of the two formats and remove every other key that the README
  lists under *Client certificates*.

### Changed

- **`kariricode/exception` ^3.0 is required.** 2.x is no longer accepted, because its support ends.
  Exception 3.0 changes no class, family, code or message of the exceptions of this package. Only code that
  uses `InvalidCodeBlockException`, `InvalidErrorCodeTableException` or `InvalidFailureException` of
  `kariricode/exception` may have to change: 3.0 replaces the last two by six classes, and every one is
  built by a named constructor. See its
  [upgrade guide](https://github.com/KaririCode-PHP/exception/blob/main/UPGRADE.md#upgrading-from-2x-to-30).
  Composer installs `kariricode/http` 6.3 and `kariricode/router` 6.0.3 or later with it, the first
  versions for Exception 3.
- The checks of this repository run on KaririCode DevKit 1.15.0, which also limits the cognitive
  complexity of a method to 15. Applications are not affected.
- The tests that expect a refusal are grouped as `fail-closed`, and
  `composer security` runs them.
- The package declares KaririCode Specification 4.11.0 (`extra.kariricode.spec`), and its quality
  record is [QD-V4110-COMPLIANCE](docs/quality/QD-V4110-COMPLIANCE.md). CI runs the gates with
  KaririCode DevKit 1.15.0, pinned by version and SHA-256.

### Documentation

- The README and SECURITY.md name each key that a trusted proxy must write or
  remove, and say where the dates and the subject of a forwarded certificate
  come from. A proxy that forwards no dates must refuse expired certificates
  itself.
- *Limits* says what happens to a call without a deadline and to one whose client
  has gone away, and how to answer a JSON message without fields.
- SECURITY.md says within how many days a confirmed vulnerability is corrected.
- The README opens with what the library is for, its use cases and its
  feature families (Specification 4.11.0 §17.2, E-101).

## [6.0.1] — 2026-12-20

### Documentation

- Route private vulnerability reports to security@kariricode.org and clarify the
  support boundaries in `SECURITY.md`. No runtime changes.

## [6.0.0] — 2026-12-18

Conformance with KaririCode Specification 4.8.1: each failure has its own
final class (ADR-008), and an instruction lane keeps the work of each unary
call (ADR-009). Calls, framing, metadata, the JSON codec and client
certificates behave as before. The README's "Upgrading from 5.x" maps every
5.x named constructor.

### Changed

- **Breaking:** one final class per code (§8.4, E-073, E-074; ADR-008):
  twenty-one classes, such as `InvalidMetadataKeyException` (1910),
  `MessageTooLargeException` (1930) and `ForeignMethodException` (1945),
  built by named constructors that take no text from their callers.
  `InvalidMessageException`, `FrameException` (with `$status`) and
  `InvalidConfigurationException` become interfaces of their codes, so a
  `catch` of them keeps working; `GrpcException` marks every failure and
  declares `$errorCode`.
- **Breaking:** a peer of the wrong form (1916), a message JSON cannot
  encode (1920) and `GrpcNormalizer` given another request (1950) are
  Configuration failures (E-076): the code of the application or of its
  transport fixes them, so `UnaryHandler` answers `INTERNAL` and reports
  them to `onError` instead of answering `INVALID_ARGUMENT`.
- **Breaking:** requires kariricode/http ^6.0.1 and kariricode/router
  ^6.0.1.
- The names a failure carries are typed data: `$limit`, `$service`,
  `$method`, `$path`.
- Tests carry `#[Test]` and no `test` prefix (§19.8).
- Declares KaririCode Specification 4.8.1; the toolchain is kcode 1.9.0.
- The lock moves to kariricode/contract 2.17.1, kariricode/exception 2.2.1,
  kariricode/http 6.0.1 and kariricode/router 6.0.1.
- `Wire\Timeout` reads the amount with one cast of the checked value
  instead of two substrings, and a test checks the `ErrorInfo` detail of
  `Status::of()`: the five mutants that 5.0.0 left escaped are gone.

### Added

- An instruction lane (§13.4, E-078; ADR-009): `grpc-unary` serves 100
  calls, their bodies framed before the passes, through framing, the
  request with four metadata entries, a peer and a grpc-timeout, an API-key
  interceptor, a JSON service and the framed answer, in the `opcache` and
  `jit` modes, through `composer perf-cachegrind`.
- `tests/Conformance/ExceptionShapeTest.php` and `TestNamesTest.php` keep the
  exceptions to §8.4 and the test names to §19.8 on every run;
  `tests/Unit/Exception/NamedConstructorsTest.php` checks the code, the
  family, the message and the data of every named constructor.

## [5.0.0] — 2026-12-17

The folders of `src/` follow the project structure of the KaririCode
Specification (§31). No behaviour changes: the moved classes keep their
names and their code, and only their namespaces change.

### Changed

- **Breaking:** only the roles of §31 stay at the top of `src/`
  (`Contract`, `ValueObject`, `Core`, `Configuration`, `Exception`,
  `Event`, `Integration`, `Provider`, plus `Enum` and `Attribute`); the
  folders of the domain move under `Core/`. Update the imports:

  | 4.x | 5.0 |
  |---|---|
  | `KaririCode\Grpc\Codec\` | `KaririCode\Grpc\Core\Codec\` |
  | `KaririCode\Grpc\Handler\` | `KaririCode\Grpc\Core\Handler\` |
  | `KaririCode\Grpc\Message\` | `KaririCode\Grpc\Core\Message\` |
  | `KaririCode\Grpc\Server\` | `KaririCode\Grpc\Core\Server\` |
  | `KaririCode\Grpc\Wire\` | `KaririCode\Grpc\Core\Wire\` |

- The tests mirror the new folders.
- Every method call, static call and `new` with three or more arguments
  in `src/` names them (§30): 19 calls.
- Requires kariricode/http ^5.0, which moved its folders the same way.
- Requires kariricode/router ^5.0, which moved its folders the same way.
- The lock moves to kariricode/contract 2.16.1, kariricode/exception
  2.1.12, kariricode/http 5.0.0 and kariricode/router 5.0.0.

### Added

- `tests/Conformance/ProjectStructureTest.php` keeps the folders of
  `src/` and `tests/` to §31, and `NamedArgumentsTest.php` keeps the calls
  to §30, on every run.

## [4.1.0] — 2026-12-12

### Added

- `Message\Status::of(Failure)`: the status of a kariricode/exception
  `Failure`, with the code KaririCode Specification ADR-001 sets for its
  category, its text as the message, and its code, field errors and delay
  as `ErrorInfo`, `FieldViolation` and `RetryInfo` details (ADR-007).

### Fixed

- `UnaryHandler` answered every exception but a `StatusException` with
  `INTERNAL`. It now answers the status of the exception's category: a
  `NotFound` is `NOT_FOUND`, an open circuit `UNAVAILABLE`, a rejected
  credential `UNAUTHENTICATED`. Only the faults of the server reach the
  error reporter, and their message stays generic.

### Changed

- Requires kariricode/exception `^2.1` and kariricode/contract `^2.14.1`,
  whose `ValidationError` `Status` reads.

## [4.0.0] — 2026-11-27

First published release, under the package name kariricode/grpc (the
repository was a placeholder named grpc-handler). The code is the reviewed
4.0 (kariricode-grpc-v4.0, 2026-03-03), brought to KaririCode Spec V4.3.3
before publication; the changes below are relative to it.

### Security

- **Forged client identities.** `MutualTlsInterceptor` read
  x-forwarded-client-cert and x-client-cert-dn from every client, so any
  client could claim any certificate. The certificate now counts only from
  the transport (an attribute) or from a trusted proxy, and that metadata is
  removed for everyone else (ADR-005).
- **Pinning and validity bypass.** A certificate without fingerprint
  skipped fingerprint pinning, and validity dates were never checked. Pins
  now refuse a missing fingerprint, and the validity period is checked on
  an injected PSR-20 clock.
- **Ambiguous forwarded chains.** The first `Subject="..."` of an XFCC
  header was taken, whatever element it came from, and escapes were not
  read. A header with more than one element is refused, values are read
  with the header's quoting rules, and DN escapes such as `O=a\,CN=admin`
  are kept.
- **Internal errors leaked to clients.** `UnaryHandler` answered any
  exception with INTERNAL carrying the exception's message (SQL, paths). The
  message is now the fixed "Internal error", and the exception goes to an
  optional server-side reporter (ADR-001).
- **Header injection through metadata.** `Metadata` accepted any key and
  value, so CR or LF in a value, or `grpc-status` as a custom key, reached
  the transport. Keys and values are now checked against gRPC over HTTP/2,
  and `grpc-` keys are refused (1910–1912, ADR-006).
- **Client input reflected.** The status for an unknown method repeated the
  service and method names the client sent, and a refused certificate
  repeated its CN. Those messages are fixed now (ADR-003).

### Fixed

- `ProtobufCodec` masked every varint with `0xFFFFFFFFFFFFFFFF`, a float in
  PHP, so every tag and integer was written as zero and decoding its own
  output gave garbage and warnings; it also numbered fields by position,
  read past the end of truncated input and refused 32-bit fields. It is
  removed: messages are bytes, and protobuf services decode them with their
  generated classes (ADR-002).
- The deadline was checked before the call only, against `microtime()`. It
  is checked before and after, on a PSR-20 clock, and a late answer is
  replaced by DEADLINE_EXCEEDED.
- Undeclared methods and streaming methods were dispatched to the service.
  A service registered with method descriptors now receives only its
  declared unary methods; the rest get UNIMPLEMENTED.
- The registry accepted a service twice and descriptors of other services;
  both are refused at registration (1941–1945).
- `InterceptorPipeline::pipe()` changed the pipeline in place, and its
  comment named the last interceptor as the outermost when it was the first.
- `JsonCodec::decode()` returned `[]` for JSON that was not an object; it is
  refused now (1919), as is malformed JSON (1918), and encoding failures are
  reported (1920).
- `GrpcNormalizer::normalize()` relied on `assert()`, which production
  configurations disable; anything other than a `GrpcRequest` is refused
  (1950).
- composer.json required only PHP, while `GrpcNormalizer` imported
  kariricode/router and `MutualTlsInterceptor` kariricode/http. Both are
  dependencies now, with kariricode/exception and psr/clock.
- `StatusCode::tryFromCode()` kept a static map (static state, §18).

### Changed

These break code written against the reviewed 4.0, which was never
published:

- `GrpcRequest` and `GrpcResponse` carry the message bytes (`$message`)
  instead of an array (`$payload`). `GrpcRequest` gains `fromPath()`, the
  peer address, attributes and `withCallType()`, `withPeer()`,
  `withAttribute()`; its deadline is a `DateTimeImmutable` checked with
  `isDeadlineExceeded($now)`.
- `GrpcResponse::unimplemented($service, $method)` is gone; use
  `GrpcResponse::error(Status::unimplemented())`.
  `Status::unimplemented()` takes an optional message instead of the
  service and method.
- Exceptions: `GrpcException` and `ServiceException` are replaced by five
  final classes in kariricode/contract families with codes 1900–1999 from
  `GrpcCode` (ADR-003); a service ends a call with
  `StatusException::failed(Status)`.
- Enums carry their wire values (E-003): `StatusCode` is backed by the
  status number (`->value` and `tryFrom()` replace `numericCode()` and
  `tryFromCode()`), `CallType` by its router method (`tryFrom()` replaces
  `fromRouterMethod()`), `CompressionAlgorithm` by its grpc-encoding name
  (`->value` replaces `wireValue()`, `fromHeader()` replaces
  `fromWireValue()`).
- `Interceptor::intercept()` takes a `\Closure` as `$next`;
  `InterceptorPipeline` is immutable, built with `with()` or a list, and
  `process()` takes a `\Closure`.
- `UnaryHandler::__construct(ServiceRegistry, InterceptorPipeline,
  ClockInterface, ?Closure $onError)`.
- `ServiceRegistry::register()` takes descriptors as variadic arguments and
  gains `describes()`.
- `MutualTlsInterceptor` moved to `Integration\`; the accepted certificate
  is the `CLIENT_CERTIFICATE` attribute instead of the
  x-validated-client-cert metadata.
- `Metadata` refuses invalid keys and values instead of trimming them.

### Added

- `Wire\MessageFramer` and `Wire\MessageFrame` (Length-Prefixed-Message
  with a receive limit), `Wire\Timeout` (grpc-timeout),
  `Wire\StatusMessage` (grpc-message percent-encoding).
- `Integration\ForwardedClientCertificate` (Envoy XFCC) and
  `Integration\Silently`.
- `Server\SystemClock` (PSR-20), the error reporter of `UnaryHandler`, and
  `Status::alreadyExists()` and `Status::resourceExhausted()`.
- Documentation: SPEC-001, ADR-001 to ADR-006, SECURITY.md, CONTRIBUTING.md
  and a quality report.
- Quality gates through KaririCode Devkit (ADR-004), a conformance suite,
  and CI with the actions pinned by commit SHA.

### Removed

- `Codec\ProtobufCodec` (see Fixed).
- `require-dev`: the toolchain comes from `devkit.php`.

[Unreleased]: https://github.com/KaririCode-PHP/grpc/compare/v6.1.0...HEAD
[6.1.0]: https://github.com/KaririCode-PHP/grpc/compare/v6.0.1...v6.1.0
[6.0.1]: https://github.com/KaririCode-PHP/grpc/compare/v6.0.0...v6.0.1
[6.0.0]: https://github.com/KaririCode-PHP/grpc/compare/v5.0.0...v6.0.0
[5.0.0]: https://github.com/KaririCode-PHP/grpc/compare/v4.1.0...v5.0.0
[4.1.0]: https://github.com/KaririCode-PHP/grpc/compare/v4.0.0...v4.1.0
[4.0.0]: https://github.com/KaririCode-PHP/grpc/releases/tag/v4.0.0
