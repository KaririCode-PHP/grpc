# ADR-009 — An Instruction Lane for a Unary Call

**Status:** Accepted (6.0.0)
**Date:** 2026-12-18

## Context

KaririCode Specification 4.8.1 §13.4 (E-078) keeps the speed of a component
on the request path with instruction lanes that Valgrind counts, in the
`opcache` and `jit` modes, against a committed baseline. Every call a gRPC
server answers crosses this package: the length-prefixed framing, the
request built from the :path and the metadata, the grpc-timeout, the
interceptors, the dispatch and the status message. No lane measured it.

## Decision

- One lane, `grpc-unary` (`tools/quality/lane-unary.php`): a pass serves
  100 calls whose bodies are framed before the passes. Each parses the
  length-prefixed message, builds the request from its :path with four
  metadata entries, a peer and a grpc-timeout, runs it through an
  interceptor that checks an API key and a service that decodes and
  encodes JSON, frames the answer and encodes its status message.
- The lane runs in the `opcache` and `jit` modes with a tolerance of 1%,
  through `composer perf-cachegrind`, against
  `tools/quality/devkit-instructions.json`.
- CI does not run Valgrind: the quality record states the counts of a local
  run on the PHP build of the baseline, and `composer perf-cachegrind`
  repeats them.

## Consequences

### Positive

- A change that slows the call path by more than 1% fails the lane before
  it ships, under the JIT as under OPcache.

### Negative

- The lane counts the JSON codec too; a service that decodes protobuf pays
  its own costs, which the lane does not see.

## Alternatives Considered

- **A lane per step (framing, metadata, dispatch).** Rejected: one call is
  what a server pays, and the steps are short enough that per-step counts
  would drown in the lane's own loop.
- **Build the requests before the passes.** Rejected: building the request
  from the :path and the metadata is work the package does on every call.

## References

- KaririCode Specification 4.8.1 §13.4; erratum E-078.
- ADR-001; ADR-004; ADR-006.
