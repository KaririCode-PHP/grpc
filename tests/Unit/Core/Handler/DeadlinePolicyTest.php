<?php

declare(strict_types=1);

namespace KaririCode\Grpc\Tests\Unit\Core\Handler;

use KaririCode\Grpc\Core\Handler\DeadlinePolicy;
use KaririCode\Grpc\Core\Message\GrpcRequest;
use KaririCode\Grpc\Exception\GrpcCode;
use KaririCode\Grpc\Exception\InvalidLimitException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(DeadlinePolicy::class)]
final class DeadlinePolicyTest extends TestCase
{
    /** @return iterable<string, array{DeadlinePolicy, float|null, float|null}> the policy, the seconds that the client gives, and those that the call gets */
    public static function deadlines(): iterable
    {
        yield 'no policy and no deadline' => [new DeadlinePolicy(), null, null];
        yield 'no policy' => [new DeadlinePolicy(), 9.0, 9.0];
        yield 'the default' => [new DeadlinePolicy(default: 0.25), null, 0.25];
        yield 'the default leaves the deadline of the client' => [new DeadlinePolicy(default: 5.0), 9.0, 9.0];
        yield 'the longest' => [new DeadlinePolicy(longest: 60.0), 61.0, 60.0];
        yield 'within the longest' => [new DeadlinePolicy(longest: 60.0), 59.0, 59.0];
        yield 'the longest for a call without a deadline' => [new DeadlinePolicy(longest: 60.0), null, 60.0];
        yield 'a default beyond the longest' => [new DeadlinePolicy(default: 90.0, longest: 60.0), null, 60.0];
    }

    #[Test]
    #[DataProvider('deadlines')]
    public function aCallGetsItsOwnDeadlineUnlessThePolicySaysAnother(DeadlinePolicy $policy, ?float $asked, ?float $given): void
    {
        $now = new \DateTimeImmutable('2026-11-27 12:00:00.5', new \DateTimeZone('UTC'));
        $after = static fn(?float $seconds): ?\DateTimeImmutable => $seconds === null ? null : $now->modify(sprintf('+%d microseconds', $seconds * 1_000_000));
        $request = (new GrpcRequest('shop.Cart', 'Get'))->withDeadline($after($asked));

        $applied = $policy->applied($request, $now);

        self::assertEquals($after($given), $applied->deadline);
        self::assertSame($asked === $given, $applied === $request, 'a request that keeps its deadline is not copied');
    }

    /** @return iterable<string, array{string, float}> */
    public static function timesThatAreNoLimit(): iterable
    {
        foreach (['default', 'longest'] as $limit) {
            foreach ([0.0, -1.0, \INF, \NAN] as $seconds) {
                yield "{$limit}: {$seconds}" => [$limit, $seconds];
            }
        }
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('timesThatAreNoLimit')]
    public function aLimitIsAFiniteTimeAboveZero(string $limit, float $seconds): void
    {
        try {
            $limit === 'default' ? new DeadlinePolicy(default: $seconds) : new DeadlinePolicy(longest: $seconds);
            self::fail('The limit was accepted.');
        } catch (InvalidLimitException $refused) {
            self::assertSame([$limit, GrpcCode::NonPositiveLimit], [$refused->limit, $refused->errorCode]);
        }
    }
}
