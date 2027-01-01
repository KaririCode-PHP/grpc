<?php

declare(strict_types=1);

namespace KaririCode\Grpc\Core\Wire;

use KaririCode\Grpc\Exception\InvalidTimeoutException;

/**
 * Reads the grpc-timeout header: one to eight digits and a unit (H hours,
 * M minutes, S seconds, m milliseconds, u microseconds, n nanoseconds).
 * deadline() turns it into the absolute deadline a GrpcRequest carries,
 * counted from the moment the transport received the call.
 *
 * ARFA 1.3: P2 (wire value → domain value). Spec V4.3.3: final, stateless
 * functions.
 *
 * Preconditions: the value has exactly that form (1917): no sign, no
 * space, no fraction. $now is in UTC, as SystemClock gives it: in a time
 * zone with summer time, a deadline across its end is an hour too late.
 *
 * Thread-safety: stateless; safe to share.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Grpc\Core\Wire\Timeout;
 *
 * assert(Timeout::seconds('250m') === 0.25);   // m is milliseconds, M minutes
 *
 * $received = new DateTimeImmutable('2026-03-01 12:00:00 UTC');
 * assert(Timeout::deadline('2M', $received)->format('H:i:s') === '12:02:00');
 * ```
 *
 * References: gRPC over HTTP/2 (Timeout, TimeoutValue, TimeoutUnit);
 * ADR-006.
 *
 * @see https://github.com/grpc/grpc/blob/master/doc/PROTOCOL-HTTP2.md#requests
 *
 * @api
 */
final class Timeout
{
    /** Microseconds per unit. */
    private const array UNITS = ['H' => 3_600_000_000, 'M' => 60_000_000, 'S' => 1_000_000, 'm' => 1000, 'u' => 1];

    public static function seconds(string $value): float
    {
        return self::microseconds($value) / 1_000_000;
    }

    public static function deadline(string $value, \DateTimeImmutable $now): \DateTimeImmutable
    {
        return self::later(self::microseconds($value), $now);
    }

    /** The instant so many seconds after the given one, to the microsecond. */
    public static function after(float $seconds, \DateTimeImmutable $now): \DateTimeImmutable
    {
        return self::later((int) min(round($seconds * 1_000_000.0), 1e17), $now);
    }

    /** Added to the timestamp: modify() adds to the clock on the wall, which summer time sets back by an hour. */
    private static function later(int $microseconds, \DateTimeImmutable $now): \DateTimeImmutable
    {
        $total = $now->getMicrosecond() + $microseconds;

        return $now->setTimestamp($now->getTimestamp() + intdiv($total, 1_000_000))->setMicrosecond($total % 1_000_000);
    }

    /** The timeout in whole microseconds. */
    private static function microseconds(string $value): int
    {
        if (preg_match('/\A[0-9]{1,8}[HMSmun]\z/', $value) !== 1) {
            throw InvalidTimeoutException::malformed();
        }

        // The grammar holds: (int) reads the leading digits and stops at the unit, the last byte.
        return self::scaled((int) $value, $value[-1]);
    }

    /** Nanoseconds round up, so a timeout never shortens to zero. */
    private static function scaled(int $amount, string $unit): int
    {
        return $unit === 'n' ? intdiv($amount + 999, 1000) : $amount * self::UNITS[$unit];
    }
}
