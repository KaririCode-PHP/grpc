# Security Policy

## Policy boundaries

This policy covers official KaririCode releases and this repository's
published material. An upstream flaw is in scope even if first found in a
downstream application. Use synthetic data in reports; do not send credentials,
customer data, or production dumps.

Application teams review their integrations and operate their own deployments.
This policy does not offer incident response for third-party systems, a fixed
service level, or any additional warranty. It does not change the applicable
license, separate written agreements, or rights and obligations under
applicable law. This policy is not permission to test any system.

## Supported versions

| Version | Supported |
|---|---|
| 6.x | yes |
| < 6.0 | no |

## Reporting a vulnerability

Report it privately through GitHub's
[security advisories](https://github.com/KaririCode-PHP/grpc/security/advisories/new),
or by e-mail to [security@kariricode.org](mailto:security@kariricode.org). Please do not open a public
issue.

## Risk-based remediation targets

For supported releases, a confirmed vulnerability in this package, in a runtime
dependency or in the tools that build a release is corrected within these
calendar days, counted from the day its severity is confirmed (ASVS 5.0 V15.1.1):

| Priority | Remediation target |
|---|---|
| Critical or actively exploited | Immediate triage; within 7 days |
| High | Within 30 days |
| Medium | Within 90 days |
| Low | Within 180 days |

They are targets, not guarantees. Specification §24.6 applies as well: a report is
acknowledged within 7 days and triaged within 14, in private, and disclosure is
coordinated. A stricter deadline of another policy comes first. An exception
records its reason, the mitigation, an owner and an expiry date.

## Threat model

The package receives calls a transport built from client bytes, runs
application code, and returns statuses and metadata the transport writes
back.

| Threat | Defence | Residual risk |
|---|---|---|
| Identity forged through metadata: a client sends x-forwarded-client-cert or x-ssl-client-dn itself | proxy metadata counts only when the peer is a trusted proxy (`TlsConfiguration::$trustedProxies`) and is removed for everyone else; with `proxyKeys`, only the keys that the proxy writes count; the transport's own TLS result travels in an attribute the client cannot set (ADR-005) | the keys that a listed proxy writes are trusted as they are: one that it writes only for some calls is the client's in the others. `proxyKeys` removes the keys it never writes; without the option the proxy has to (README, *Client certificates*) |
| Ambiguous proxy metadata read in the attacker's favour | an XFCC header with more than one element, two values of one key and both formats in one call are refused; DN escapes such as `O=a\,CN=admin` are kept | a proxy that appends to the header instead of replacing it has all its calls refused; a header with one element that the proxy did not write is not recognised as false |
| Pinning bypass with a certificate that has no fingerprint; expired certificates | pins refuse a missing fingerprint, and with kariricode/http 7 a pin is a SHA-256 digest and the fingerprint of `x-ssl-client-*` is computed from the forwarded certificate; the validity period is checked on an injected clock when the dates are known. A proxy that forwards no dates must refuse expired certificates itself | certificates are not checked against a revocation list or OCSP: the TLS layer does that, or nobody does. Without dates, an expired certificate passes |
| Header injection through metadata or the status message: CR, LF or NUL in a value, `grpc-status` as a custom key | `Metadata` refuses keys outside 0-9, a-z, `_`, `-`, `.`, keys starting with `grpc-`, and non-printable ASCII values; grpc-message is percent-encoded (ADR-006) | the transport writes the headers: one that uses a value before `Metadata` or `StatusMessage` has checked it gets no protection |
| Memory exhaustion through a huge declared message length | the 4-byte length is checked against the receive limit (4 MiB) before the message is buffered: RESOURCE_EXHAUSTED | the limit is for one message: the transport limits the calls that run together and the size after decompression |
| Internal details leaked in errors: SQL, paths, stack traces in exception messages | a fault of the server becomes INTERNAL with the generic text of kariricode/exception; the detail goes to the server-side reporter (ADR-001, ADR-007) | the text of a client fault (Validation, Protocol, NotFound) reaches the client, and so does every `StatusException`: the application decides what they say |
| Client input reflected in statuses or logs | status messages for unknown services and methods are fixed; exception messages are fixed text (E-047) | a service that puts input into its own statuses or logs is on its own |
| Undeclared methods reached through a service's `handle()` | a service registered with descriptors only receives its declared unary methods | a service registered without descriptors gets every method name and has to refuse the unknown ones |
| Calls answered after the client gave up | the deadline is checked before and after the call, whether the client, the `DeadlinePolicy` or an interceptor set it | a running method is not interrupted, and a client that went away is not noticed: a method that runs long reads `$request->deadline`. Without a `DeadlinePolicy` a call without `grpc-timeout` has no deadline |
| Malformed names in the :path used as router input | service and method names are checked against the protobuf identifier grammar | a well-formed name may still be unknown: the router or the registry answers it |

Out of scope, by design:

- HTTP/2, TLS and compression: the transport implements them; the framer
  reports the compressed flag and leaves decompression (and its size limit)
  to the transport.
- Authorization beyond the certificate's DN: services decide with the
  certificate and metadata they receive.
- Rate limits and concurrency limits: the transport or an interceptor sets
  them.
- Encoding `Status::$details` as grpc-status-details-bin: it needs protobuf.

## Supply chain

- Runtime dependencies: `kariricode/contract` (shared types), `kariricode/exception`
  (the bases of the exceptions), `kariricode/http` (client certificates and TLS
  settings), `kariricode/router` (the form of a request) and `psr/clock`. The PHP
  extension openssl is optional ([Requirements](README.md#requirements)).
- `composer.lock` and `devkit.lock` are committed. `composer security` audits the
  runtime and the toolchain, scans the tree for secrets and runs the fail-closed tests.
- `composer sbom` writes a CycloneDX 1.5 document; CI keeps it as a build artifact.
- CI checks the SHA-256 of KaririCode DevKit before it runs, pins every action by its
  full commit SHA and runs the dependency review on pull requests.
- Each release is a signed tag (Specification 4.11.0 §32.2).

## ASVS 5.0 requirement map

The target is level 1; level 2 rows are listed where the package already
helps. ASVS verifies applications, so each row names what the package does
and what stays with the application; the threat model above gives the
reasoning. The package stores no credentials and keeps no sessions.
Requirement texts:
[OWASP ASVS 5.0.0](https://github.com/OWASP/ASVS/tree/v5.0.0).

| Requirement | Level | What the package does | Left to the application | Evidence |
|---|---|---|---|---|
| V1.2.1 output encoding (headers) | 1 | `grpc-message` is percent-encoded outside printable ASCII; metadata refuses keys outside the grammar, `grpc-` keys and non-printable values, so no CR, LF or NUL reaches a header (ADR-006) | — | `aStatusMessageIsPercentEncodedOutsidePrintableAscii`, `keysOutsideTheGrammarAreRefused`, `grpcKeysBelongToTheProtocol`, `asciiValuesHoldPrintableAsciiOnly` |
| V2.2.1 input validation | 1 | service and method names follow the protobuf identifier grammar; a service registered with descriptors sees only its declared methods; deadlines are checked before and after the call | — | `aDescriptorWithAMalformedNameIsRefused`, `aDescribedServiceNeverSeesAnUnknownMethod`, `aCallPastItsDeadlineIsNotStarted`, `aCallThatOutlivesItsDeadlineEndsWithDeadlineExceeded` |
| V4.1.3 headers from intermediaries | 2 | proxy metadata (`x-forwarded-client-cert`, `x-ssl-client-dn`) counts only from a peer in `TlsConfiguration::$trustedProxies` and is removed for everyone else; the transport's own TLS result travels in an attribute a client cannot set and wins over proxy metadata | name the keys that the proxy writes (`proxyKeys`) and list only proxies that write or remove them on each request (README, *Client certificates*) | `aClientCannotForgeProxyMetadata`, `onlyTheKeysOfTheNamedFormatAreReadAndAllOthersAreRemoved`, `attributesAreServerSideValues`, `theTransportsCertificateWinsOverProxyMetadata` |
| V12.1.3 client certificates | 2 | an XFCC header with more than one element, or malformed, refuses the call, and so do two values of one key and both formats in one call; DN escapes survive; pins refuse a certificate without a fingerprint, and a forwarded certificate counts with its own digest, not with the one beside it; the validity period is checked on an injected clock when the dates are known; a proxy that reports a failed verification refuses the call | when you pin, have a proxy that writes `x-ssl-client-*` forward the certificate; have a proxy that forwards no dates refuse expired certificates; decide authorization from the certificate's DN in the service | `anAmbiguousOrMalformedForwardedCertificateRefusesTheCall`, `ambiguousProxyMetadataRefusesTheCall`, `onlyQuotesAreUnescapedSoDnEscapesSurvive`, `pinningRefusesUnpinnedCertificatesAndThoseWithoutFingerprint`, `aPinIsComparedWithTheForwardedCertificateAndNotWithTheDigestBesideIt`, `aPinMatchesTheHashThatEnvoyComputes`, `aCertificateOutsideItsValidityPeriodIsRefused`, `aProxyThatReportsAFailedVerificationRefusesTheCall` |
| V15.2.2 resource-demanding functionality | 2 | the 4-byte length prefix is checked against the receive limit (4 MiB) before the message is buffered (RESOURCE_EXHAUSTED); `DeadlinePolicy` gives every call a deadline and a longest one | set a `DeadlinePolicy`; set rate, concurrency and decompression limits in the transport | `theLimitIsCheckedFromThePrefix`, `theLimitIsAtLeastOneByte`, `theServiceGetsTheDeadlineOfThePolicy` |
| V16.5.1 generic error messages | 2 | a fault of the server becomes INTERNAL with a generic message and the detail goes to the server-side reporter; a client fault shows only the text kariricode/exception allows; statuses for unknown services and methods are fixed text | — | `anyOtherExceptionIsReportedAndBecomesAFixedInternalError`, `aFailingReporterStillAnswersInternal`, `anUnknownServiceIsUnimplemented`, `StatusOfFailureTest` |
