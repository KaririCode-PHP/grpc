<?php

declare(strict_types=1);

namespace KaririCode\Grpc\Core\Handler;

use KaririCode\Grpc\Core\Message\GrpcRequest;
use KaririCode\Grpc\Core\Wire\Timeout;
use KaririCode\Grpc\Exception\InvalidLimitException;

/**
 * The deadlines a server gives its calls: one for a call that names none,
 * and the longest one that a client may ask for. Without it a client that
 * sends no grpc-timeout, or one of years, holds a worker for as long as the
 * service runs.
 *
 * ARFA 1.3: P2 (before the dispatch stage). Spec V4.3.3: final readonly.
 *
 * Preconditions: each number of seconds is finite and above 0, or null for
 * no such limit; InvalidLimitException (1940) otherwise. A call without a
 * deadline gets the shorter of the two, when there is one.
 *
 * Thread-safety: immutable; safe to share.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Grpc\Core\Handler\DeadlinePolicy;
 * use KaririCode\Grpc\Core\Message\GrpcRequest;
 *
 * $policy = new DeadlinePolicy(default: 5.0, longest: 60.0);
 * $now = new DateTimeImmutable('2026-11-27 12:00:00 UTC');
 * $request = GrpcRequest::fromPath('/shop.Cart/Get');
 *
 * assert($policy->applied($request, $now)->deadline == $now->modify('+5 seconds'));
 * $patient = $request->withDeadline($now->modify('+1 hour'));
 * assert($policy->applied($patient, $now)->deadline == $now->modify('+60 seconds'));
 * ```
 *
 * References: gRPC deadlines; ADR-001.
 *
 * @see https://grpc.io/docs/guides/deadlines/
 *
 * @api
 */
final readonly class DeadlinePolicy
{
    public function __construct(
        public ?float $default = null,
        public ?float $longest = null,
    ) {
        foreach (['default' => $default, 'longest' => $longest] as $limit => $seconds) {
            if ($seconds !== null && (!is_finite($seconds) || $seconds <= 0.0)) {
                throw InvalidLimitException::notAPositiveTime($limit);
            }
        }
    }

    /** The request with the deadline that it gets here: its own, unless it has none or a longer one. */
    public function applied(GrpcRequest $request, \DateTimeImmutable $now): GrpcRequest
    {
        $longest = $this->longest === null ? null : Timeout::after($this->longest, $now);
        $asked = $request->deadline ?? ($this->default === null ? null : Timeout::after($this->default, $now));
        $deadline = $longest !== null && ($asked === null || $asked > $longest) ? $longest : $asked;

        return $deadline === $request->deadline ? $request : $request->withDeadline($deadline);
    }
}
