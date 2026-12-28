# QD-V4110-COMPLIANCE: kariricode/grpc

Quality record of version 6.1.0 against KaririCode Specification 4.11.0 (§29.4).
The gates ran on 2026-12-28 on revision [`0eaff0ddc`](https://github.com/KaririCode-PHP/grpc/commit/0eaff0ddcf15a2a41f7e521db850ff85e42ceb0e),
with PHP 8.4.29, the official KaririCode DevKit 1.15.0 (`kcode.phar`, SHA-256
`27d68088e0d467b7c1f2a3349dab10608198415d88ef086192c7b56169a1bc9a`) and the tools locked in `devkit.lock`.
The commits after it add these results and corrections of documents, and change nothing else.

- **Status: PASS** (G1, G4 and G5)

**Standards:** Specification 4.11.0; ARFA 1.3 level 1; ASVS 5.0 level 1 (`composer.json`, `extra.kariricode`).

G6, the security gate of §24, runs on the exact commit of the release, so its result cannot be
in this file: the GitHub release carries its evidence.

## Gates (§29.1)

| Check | Command | Budget | Measured | Result |
|---|---|---|---|---|
| Static analysis | `composer phpstan` | level max, no error, no baseline | no error | pass |
| Code style | `composer cs-check` | no file to fix (`@PER-CS3x0`) | 0 of 79 files | pass |
| Complexity | `composer complexity` | budgets of §13, cognitive complexity included | 158 methods within the budgets, 0 accepted | pass |
| Algorithmic cost | `composer perf-audit` | no finding outside the baseline (§13.3) | 50 files, 0 findings, 0 accepted | pass |
| Instruction counts | `composer perf-cachegrind` | each lane within 1% of its baseline (§13.4) | grpc-unary: 8,696,510 opcache (-2.67%), 7,254,864 jit (-2.77%) instructions per steady pass | pass |
| Unit tests | `composer test` | every suite passes; no failure, warning, deprecation or risky test | 259 tests, 1,810 assertions | pass |
| Coverage | `kcode test --coverage` | §19.5: 90% of the domain, 80% overall | lines: 100.00% (351 of 351), domain 100.00% (179 of 179); branches: 98.46% (449 of 456), domain 99.09% (217 of 219); counted on a copy of `src/` in which the 18 unqualified calls of functions such as `substr()` have a leading backslash, because PHP 8.4 compiles each of them to two paths and the second one, a function of that name in the namespace, does not exist | pass |
| Mutation | `composer mutation` | MSI and covered-code MSI at least 80% (§19.4) | covered-code MSI 100%, 592 mutants | pass |
| Conformance | `composer test-conformance` | the rules of §29.2 pass | 31 tests, 1,061 assertions, part of the suite above | pass |
| Type coverage | `composer psalm` | error level 1, no error, no baseline | no error | pass |
| Security | `composer security` | no advisory, no secret, the fail-closed suite passes (§24) | no advisory in the project and toolchain locks, 0 secrets, 90 fail-closed tests | pass |
| Specification | `kcode spec:check` | nothing failed | 8 checks passed, 0 warnings | pass |
| Examples (§17.3) | `kcode docs:examples:run` | every example that is not illustrative runs | 51 run, 4 illustrative | pass |

## Reproduction

[CI run 52410165278](https://github.com/KaririCode-PHP/grpc/actions/runs/52410165278) ran every check above except coverage and the instruction counts,
which CI does not repeat. Coverage ran on the same revision in a container without network, with PCOV for lines and Xdebug for branches, PHP 8.4.27: `kcode test --coverage`, and PHPUnit with `--path-coverage`.
The instruction counts ran in a container without network, with Valgrind 3.24.0 and PHP 8.4.28, the build of the baseline.

## Not automated

An independent reviewer decided these gates on 2026-12-28, on revision
`0eaff0ddcf15a2a41f7e521db850ff85e42ceb0e`. The reviewer is an AI agent (Claude) that wrote
none of the changes. Another such agent had reviewed the library in depth before.

| Gate | Decision | What it rests on |
|---|---|---|
| G2, the content: C1–C5 of §17.1, the README rules of §17.2, and whether each document serves its kind (§17.6) | Accepted | An earlier reviewer read the whole README, SECURITY.md, SPEC-001, the decision records and the 6.1.0 section of the changelog against the code, and their corrections are in. This review read every text that changed since then and tried its statements: the twelve keys a proxy has to own, where the dates and the subject of a forwarded certificate come from, a call without a deadline, a JSON message without fields, and the versions that come with Exception 3. Its own corrections name exactly which metadata is refused and ask users to look at their proxy before they update. |
| G3: a manual review for P0 issues | Accepted, no P0 | The reason of the earlier refusal is gone: a call from a trusted proxy whose metadata names more than one client certificate gets UNAUTHENTICATED and does not reach the service. This review compared 6.0.1 with this commit on 120,000 random calls: the 14,321 with ambiguous metadata were all refused, every other call had the same answer, certificate and metadata, and the ten new refusal cases fail without the correction. An earlier reviewer tried hostile framing, timeouts, metadata, deadlines and exceptions and found no other critical defect; no other code under src/ has changed since 6.0.1, which this review checked token by token. |
| G4: the declared levels have evidence | Accepted | An earlier reviewer checked the six rows of the ASVS 5.0 map in SECURITY.md against the code. This review read the rows that changed since then, found all 23 tests that the map names, and tried its statements on status messages, metadata, names, undeclared methods, message size and internal errors again: they hold. The 31 conformance tests, which cover the ARFA 1.3 level 1 rules and the declarations in composer.json, and the 90 tests of the fail-closed group pass. |

The decision covers the commits after that revision as well: they add 5 corrections of documents in the reviewer's own words and this record,
and change nothing else.

The package serves calls that a transport hands over, so neither review used an HTTP/2 server, a real proxy or a gRPC client. The interceptor cannot tell which of the two formats a proxy writes: every proxy you list has to write or remove all twelve keys on each request, as the README says, and an option that names the format is left for a later version (ADR-005). This review did not repeat the complete test suite, static analysis, mutation testing or the instruction count. A deadline does not interrupt a running method and a call without one has no time limit; the README lists these limits, and a public issue keeps the smaller points.
