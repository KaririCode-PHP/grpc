# ADR-007 — Status from the Failure Model: One Meaning per Exception

**Status:** Accepted
**Date:** 2026-12-12

## Context

KaririCode Specification ADR-001 (protocol-agnostic error model) decides
that a failure is classified once, by kariricode/exception, and that each
protocol encodes the classification. ARFA 1.3 gives the encoding to each
protocol's adapter (§7.2) and puts the error boundary in the protocol layer
(§4.3.2). For gRPC that boundary is `UnaryHandler`.

Until now `UnaryHandler` answered a `StatusException` with its status and
every other exception with `INTERNAL` and a fixed message. A `NotFound`
thrown by a service, an open circuit and a rejected credential all reached
the client as `INTERNAL`, which tells a client neither what happened nor
whether to retry. gRPC's guide says `UNAVAILABLE` can be retried, `ABORTED`
retried at a higher level, and `INTERNAL` means a broken invariant.

kariricode/exception 2.1.0 adds `Failure`: category, text for the caller,
component code, field errors, delay and cause.

## Decision

- `Status::of(Failure)` gives the code Specification ADR-001 sets:
  `Validation` and `Protocol` → `INVALID_ARGUMENT`; `NotFound`,
  `Unauthenticated`, `PermissionDenied`, `ResourceExhausted`,
  `DeadlineExceeded` → their namesakes; `Conflict` → `ABORTED`; `Runtime` →
  `UNAVAILABLE`; `Configuration`, `ContainerFailure` and a Throwable without
  a family → `INTERNAL`.
- The message is the failure's text, so a fault of the server never shows
  its own message (CWE-209).
- The code, the field errors and the delay become entries of `details`,
  named after google.rpc's error details: `ErrorInfo` (`reason`),
  `FieldViolation` (`field`, `description`, `reason`) and `RetryInfo`
  (`retryDelaySeconds`). Encoding them as `grpc-status-details-bin` still
  needs protobuf and stays with the transport (ADR-002).
- `UnaryHandler` keeps answering a `StatusException` with its own status;
  any other exception becomes `Status::of(Failure::of($e))`. The error
  reporter receives the faults of the server only: a fault the caller can
  act on is an expected outcome.

## Consequences

- A client gets `NOT_FOUND`, `UNAVAILABLE` or `UNAUTHENTICATED` where it got
  `INTERNAL`; a client that retried every `INTERNAL` now retries only what
  gRPC says can be retried. This ships as a fix.
- The generic message of an internal error changes from "Internal error" to
  the text of kariricode/exception, "The server could not complete the
  request."
- The package requires kariricode/exception `^2.1`, and kariricode/contract
  `^2.14.1` directly: `Status` reads the field errors of a `Failure`, which
  are contract types.

## Alternatives Considered

- **Keep `INTERNAL` for everything but `StatusException`:** every service
  would translate its exceptions by hand, each differently, which is the
  state Specification ADR-001 ends.
- **Map the families here, without `Failure`:** a second classification,
  which drifts from HTTP's and GraphQL's.
- **Report every exception:** client faults are expected outcomes and would
  flood the reporter.

## References

- gRPC, *Status codes and their use in gRPC*; gRPC, *Error handling*.
- google/rpc/status.proto and error_details.proto; Google AIP-193.
- KaririCode Specification ADR-001; ARFA 1.3 §4.3.2 and §7.2.
- kariricode/exception ADR-005; kariricode/contract ADR-011.
- MITRE CWE-209.
