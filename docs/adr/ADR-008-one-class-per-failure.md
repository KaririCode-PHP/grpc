# ADR-008 — One Final Class per Failure

**Status:** Accepted (6.0.0; amends ADR-003)
**Date:** 2026-12-18

## Context

KaririCode Specification 4.8.1 §8.4 (errata E-073 to E-076) settles the
shape of a failure: each failure a component raises is a final class on
the base of its family; its private constructor fixes the code; each
public static named constructor states one rule and takes no text from its
caller. The family follows who can fix the failure: a call the calling code
got wrong is a Configuration failure (E-076).

kariricode/grpc 5.0.0 kept five classes for twenty-one codes (ADR-003).
`InvalidMessageException` carried eleven codes, `InvalidConfigurationException`
six and `FrameException` two. Three codes sat in a family that does not
name who fixes them: a JSON message the server cannot encode (1920) and a
peer address of the wrong form (1916) were Validation failures, which
`UnaryHandler` answers with `INVALID_ARGUMENT` as if the client had sent
something wrong, and `GrpcNormalizer` given another request (1950) was a
Validation failure of a call the router never makes.

## Decision

- **One final class per code.** Twenty-one final classes, one per
  `GrpcCode` case, each with a private constructor that fixes its code,
  such as `InvalidMetadataKeyException` (1910), `MessageTooLargeException`
  (1930) and `ForeignMethodException` (1945). `StatusException` (1900)
  and `UnsupportedRequestException` (1950) keep their names. The README
  lists every class with its named constructors.
- **The 5.x names stay as interfaces.** `InvalidMessageException`
  (1910–1920), `FrameException` (1930, 1931) and
  `InvalidConfigurationException` (1940–1945) become interfaces of their
  codes, so a `catch` of them keeps working, and `FrameException` declares
  `$status`, so `$e->status` keeps working too. A new marker,
  `GrpcException`, takes every failure of the package and declares
  `$errorCode`.
- **Families by who fixes the failure (E-076).** A message the server
  cannot encode as JSON (1920), a peer the transport sets without the form
  of an IP address (1916) and `GrpcNormalizer` given another request
  (1950) become Configuration failures: the code of the application or of
  its transport fixes them, and `UnaryHandler` answers `INTERNAL` and
  reports them to `onError` (ADR-007). The values a client sends stay
  Validation failures, and the framing failures Protocol ones.
- **No text from callers.** Messages are fixed; the names in them come from
  the application's own code, quoted, and are typed data too (`$limit`,
  `$service`, `$method`, `$path`).

## Consequences

### Positive

- A handler reads the class, or catches an interface as before; each rule
  has one wording, written once in its class.
- A client is never told that it sent something wrong when the server
  failed: 1916, 1920 and 1950 answer `INTERNAL`.

### Negative

- A major release: the named constructors change, and a `catch` of
  `Validation` no longer takes 1916, 1920 or 1950. The README's
  "Upgrading from 5.x" maps every 5.x named constructor.

## Alternatives Considered

- **Keep the five classes.** Rejected: §8.4 gives each code its class.
- **Keep 1916, 1920 and 1950 Validation failures.** Rejected: the client
  can fix none of them, and `INVALID_ARGUMENT` would tell it the opposite.

## References

- KaririCode Specification 4.8.1 §8.4; errata E-047, E-073 to E-076.
- ADR-003; ADR-007.
