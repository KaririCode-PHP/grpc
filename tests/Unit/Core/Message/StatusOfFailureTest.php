<?php

declare(strict_types=1);

namespace KaririCode\Grpc\Tests\Unit\Core\Message;

use Closure;
use KaririCode\Contract\Exception\Configuration;
use KaririCode\Contract\Exception\Conflict;
use KaririCode\Contract\Exception\ContainerFailure;
use KaririCode\Contract\Exception\DeadlineExceeded;
use KaririCode\Contract\Exception\NotFound;
use KaririCode\Contract\Exception\PermissionDenied;
use KaririCode\Contract\Exception\Protocol;
use KaririCode\Contract\Exception\ResourceExhausted;
use KaririCode\Contract\Exception\Runtime;
use KaririCode\Contract\Exception\Unauthenticated;
use KaririCode\Contract\Exception\Validation;
use KaririCode\Contract\Result\ValidationError;
use KaririCode\Contract\Result\ValidationResult;
use KaririCode\Exception\Failure;
use KaririCode\Grpc\Core\Message\Status;
use KaririCode\Grpc\Enum\StatusCode;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Throwable;

/** Status::of() gives each category the code KaririCode Specification ADR-001 sets (ADR-007). */
#[CoversClass(Status::class)]
final class StatusOfFailureTest extends TestCase
{
    /**
     * @return iterable<string, array{Closure(): Throwable, StatusCode}>
     */
    public static function failures(): iterable
    {
        yield 'validation' => [static fn(): Throwable => new class ('amount below zero') extends \DomainException implements Validation {}, StatusCode::InvalidArgument];
        yield 'protocol' => [static fn(): Throwable => new class ('not protobuf') extends \UnexpectedValueException implements Protocol {}, StatusCode::InvalidArgument];
        yield 'not found' => [static fn(): Throwable => new class ('no cart') extends \OutOfBoundsException implements NotFound {}, StatusCode::NotFound];
        yield 'unauthenticated' => [static fn(): Throwable => new class ('token expired') extends \RuntimeException implements Unauthenticated {}, StatusCode::Unauthenticated];
        yield 'permission denied' => [static fn(): Throwable => new class ('tenant suspended') extends \RuntimeException implements PermissionDenied {}, StatusCode::PermissionDenied];
        yield 'conflict' => [static fn(): Throwable => new class ('version 3 expected') extends \RuntimeException implements Conflict {}, StatusCode::Aborted];
        yield 'resource exhausted' => [static fn(): Throwable => self::exhausted(12), StatusCode::ResourceExhausted];
        yield 'deadline exceeded' => [static fn(): Throwable => new class ('ledger took 5 s') extends \RuntimeException implements DeadlineExceeded {}, StatusCode::DeadlineExceeded];
        yield 'runtime' => [static fn(): Throwable => new class ('redis down') extends \RuntimeException implements Runtime {}, StatusCode::Unavailable];
        yield 'configuration' => [static fn(): Throwable => new class ('tax rate unset') extends \InvalidArgumentException implements Configuration {}, StatusCode::Internal];
        yield 'container failure' => [static fn(): Throwable => new class ('a -> b -> a') extends \LogicException implements ContainerFailure {}, StatusCode::Internal];
        yield 'no family' => [static fn(): Throwable => new \LogicException('SELECT * FROM carts'), StatusCode::Internal];
    }

    /**
     * @param Closure(): Throwable $build
     */
    #[Test]
    #[DataProvider('failures')]
    public function eachCategoryHasTheCodeOfSpecificationAdr001(Closure $build, StatusCode $code): void
    {
        self::assertSame($code, Status::of(Failure::of($build()))->code);
    }

    #[Test]
    public function theMessageIsTheFailuresTextAndAFaultOfTheServerHidesItsOwn(): void
    {
        self::assertSame('No cart has that id.', Status::of(Failure::of(new class ('[CT_7210] No cart has that id.') extends \OutOfBoundsException implements NotFound {}))->message);
        self::assertSame('The server could not complete the request.', Status::of(Failure::of(new \LogicException('SELECT * FROM carts')))->message);
    }

    #[Test]
    public function theCodeFieldErrorsAndDelayBecomeDetails(): void
    {
        $invalid = Status::of(Failure::invalid(self::validationResult([self::error('items.0.sku', 'required', 'The SKU is required.')])));
        $exhausted = Status::of(Failure::of(self::exhausted(12)));
        $plain = Status::of(Failure::of(new class ('no cart') extends \OutOfBoundsException implements NotFound {}));
        $coded = Status::of(Failure::of(new class ('[CT_7210] No cart has that id.') extends \OutOfBoundsException implements NotFound {}));

        self::assertSame([['type' => 'FieldViolation', 'field' => 'items.0.sku', 'description' => 'The SKU is required.', 'reason' => 'required']], $invalid->details);
        self::assertSame([['type' => 'RetryInfo', 'retryDelaySeconds' => 12]], $exhausted->details);
        self::assertSame([], $plain->details);
        self::assertSame([['type' => 'ErrorInfo', 'reason' => 'CT_7210']], $coded->details);
    }

    private static function exhausted(?int $delay): ResourceExhausted
    {
        return new class ($delay) extends \RuntimeException implements ResourceExhausted {
            public function __construct(public readonly ?int $retryAfterSeconds)
            {
                parent::__construct('quota used up');
            }
        };
    }

    private static function error(string $field, string $code, string $message): ValidationError
    {
        return new readonly class ($field, $code, $message) implements ValidationError {
            public function __construct(public string $field, public string $code, public string $message) {}
        };
    }

    /**
     * @param list<ValidationError> $errors
     */
    private static function validationResult(array $errors): ValidationResult
    {
        return new readonly class ($errors) implements ValidationResult {
            public bool $isValid;

            /** @param list<ValidationError> $errors */
            public function __construct(public array $errors)
            {
                $this->isValid = $errors === [];
            }
        };
    }
}
