<?php

declare(strict_types=1);

namespace KaririCode\Grpc\Tests\Unit\Exception;

use KaririCode\Contract\Exception\Configuration;
use KaririCode\Contract\Exception\Protocol;
use KaririCode\Contract\Exception\Runtime;
use KaririCode\Contract\Exception\Validation;
use KaririCode\Exception\CodeBlock;
use KaririCode\Grpc\Core\Message\Status;
use KaririCode\Grpc\Enum\StatusCode;
use KaririCode\Grpc\Exception\DuplicateMethodException;
use KaririCode\Grpc\Exception\DuplicateServiceException;
use KaririCode\Grpc\Exception\ForeignMethodException;
use KaririCode\Grpc\Exception\FrameException;
use KaririCode\Grpc\Exception\GrpcCode;
use KaririCode\Grpc\Exception\GrpcException;
use KaririCode\Grpc\Exception\InvalidCompressedFlagException;
use KaririCode\Grpc\Exception\InvalidConfigurationException;
use KaririCode\Grpc\Exception\InvalidDescriptorMethodException;
use KaririCode\Grpc\Exception\InvalidDescriptorServiceException;
use KaririCode\Grpc\Exception\InvalidLimitException;
use KaririCode\Grpc\Exception\InvalidMessageException;
use KaririCode\Grpc\Exception\InvalidMetadataKeyException;
use KaririCode\Grpc\Exception\InvalidMetadataValueException;
use KaririCode\Grpc\Exception\InvalidMethodNameException;
use KaririCode\Grpc\Exception\InvalidPathException;
use KaririCode\Grpc\Exception\InvalidPeerException;
use KaririCode\Grpc\Exception\InvalidServiceNameException;
use KaririCode\Grpc\Exception\InvalidTimeoutException;
use KaririCode\Grpc\Exception\JsonNotAnObjectException;
use KaririCode\Grpc\Exception\MalformedJsonException;
use KaririCode\Grpc\Exception\MessageTooLargeException;
use KaririCode\Grpc\Exception\ReservedMetadataKeyException;
use KaririCode\Grpc\Exception\StatusException;
use KaririCode\Grpc\Exception\UnencodableJsonException;
use KaririCode\Grpc\Exception\UnsupportedRequestException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(GrpcCode::class)]
#[CoversClass(DuplicateMethodException::class)]
#[CoversClass(DuplicateServiceException::class)]
#[CoversClass(ForeignMethodException::class)]
#[CoversClass(InvalidCompressedFlagException::class)]
#[CoversClass(InvalidDescriptorMethodException::class)]
#[CoversClass(InvalidDescriptorServiceException::class)]
#[CoversClass(InvalidLimitException::class)]
#[CoversClass(InvalidMetadataKeyException::class)]
#[CoversClass(InvalidMetadataValueException::class)]
#[CoversClass(InvalidMethodNameException::class)]
#[CoversClass(InvalidPathException::class)]
#[CoversClass(InvalidPeerException::class)]
#[CoversClass(InvalidServiceNameException::class)]
#[CoversClass(InvalidTimeoutException::class)]
#[CoversClass(JsonNotAnObjectException::class)]
#[CoversClass(MalformedJsonException::class)]
#[CoversClass(MessageTooLargeException::class)]
#[CoversClass(ReservedMetadataKeyException::class)]
#[CoversClass(StatusException::class)]
#[CoversClass(UnencodableJsonException::class)]
#[CoversClass(UnsupportedRequestException::class)]
final class ExceptionCatalogueTest extends TestCase
{
    /**
     * @return iterable<string, array{\Closure(): GrpcException, GrpcCode, class-string, class-string, string}>
     */
    public static function failures(): iterable
    {
        yield 'StatusException' => [static fn(): GrpcException => StatusException::failed(Status::notFound()), GrpcCode::CallFailed, Runtime::class, GrpcException::class, 'failed with status "NotFound"'];
        yield 'InvalidMetadataKeyException' => [static fn(): GrpcException => InvalidMetadataKeyException::malformed(), GrpcCode::InvalidMetadataKey, Validation::class, InvalidMessageException::class, '0-9, a-z'];
        yield 'ReservedMetadataKeyException' => [static fn(): GrpcException => ReservedMetadataKeyException::grpcPrefix(), GrpcCode::ReservedMetadataKey, Validation::class, InvalidMessageException::class, 'reserved for the protocol'];
        yield 'InvalidMetadataValueException' => [static fn(): GrpcException => InvalidMetadataValueException::notPrintableAscii(), GrpcCode::InvalidMetadataValue, Validation::class, InvalidMessageException::class, 'printable ASCII'];
        yield 'InvalidServiceNameException' => [static fn(): GrpcException => InvalidServiceNameException::malformed(), GrpcCode::InvalidServiceName, Validation::class, InvalidMessageException::class, 'dot-separated identifiers'];
        yield 'InvalidMethodNameException' => [static fn(): GrpcException => InvalidMethodNameException::malformed(), GrpcCode::InvalidMethodName, Validation::class, InvalidMessageException::class, 'one identifier'];
        yield 'InvalidPathException' => [static fn(): GrpcException => InvalidPathException::malformed(), GrpcCode::InvalidPath, Validation::class, InvalidMessageException::class, ':path'];
        yield 'InvalidPeerException' => [static fn(): GrpcException => InvalidPeerException::notAnAddress(), GrpcCode::InvalidPeer, Configuration::class, InvalidMessageException::class, 'without a port'];
        yield 'InvalidTimeoutException' => [static fn(): GrpcException => InvalidTimeoutException::malformed(), GrpcCode::InvalidTimeout, Validation::class, InvalidMessageException::class, 'one to eight digits'];
        yield 'MalformedJsonException' => [static fn(): GrpcException => MalformedJsonException::inMessage(), GrpcCode::MalformedJson, Validation::class, InvalidMessageException::class, 'not valid JSON'];
        yield 'JsonNotAnObjectException' => [static fn(): GrpcException => JsonNotAnObjectException::inMessage(), GrpcCode::JsonNotAnObject, Validation::class, InvalidMessageException::class, 'is an object'];
        yield 'UnencodableJsonException' => [static fn(): GrpcException => UnencodableJsonException::forMessage(), GrpcCode::UnencodableJson, Configuration::class, InvalidMessageException::class, 'cannot be encoded'];
        yield 'MessageTooLargeException' => [static fn(): GrpcException => MessageTooLargeException::aboveLimit(), GrpcCode::MessageTooLarge, Protocol::class, FrameException::class, 'receive limit'];
        yield 'InvalidCompressedFlagException' => [static fn(): GrpcException => InvalidCompressedFlagException::notZeroOrOne(), GrpcCode::InvalidCompressedFlag, Protocol::class, FrameException::class, '0 or 1'];
        yield 'InvalidLimitException' => [static fn(): GrpcException => InvalidLimitException::belowOne('maxMessageSize'), GrpcCode::NonPositiveLimit, Configuration::class, InvalidConfigurationException::class, '"maxMessageSize" must be at least 1'];
        yield 'InvalidDescriptorServiceException' => [static fn(): GrpcException => InvalidDescriptorServiceException::malformed('shop/Cart'), GrpcCode::InvalidDescriptorService, Configuration::class, InvalidConfigurationException::class, '"shop/Cart" is not'];
        yield 'InvalidDescriptorMethodException' => [static fn(): GrpcException => InvalidDescriptorMethodException::malformed('Add Item'), GrpcCode::InvalidDescriptorMethod, Configuration::class, InvalidConfigurationException::class, '"Add Item" is not'];
        yield 'DuplicateServiceException' => [static fn(): GrpcException => DuplicateServiceException::registered('shop.Cart'), GrpcCode::DuplicateService, Configuration::class, InvalidConfigurationException::class, '"shop.Cart" is already registered'];
        yield 'DuplicateMethodException' => [static fn(): GrpcException => DuplicateMethodException::describedTwice('/shop.Cart/Add'), GrpcCode::DuplicateMethod, Configuration::class, InvalidConfigurationException::class, '"/shop.Cart/Add" is described twice'];
        yield 'ForeignMethodException' => [static fn(): GrpcException => ForeignMethodException::ofAnotherService('/a.B/C', 'shop.Cart'), GrpcCode::ForeignMethod, Configuration::class, InvalidConfigurationException::class, '"/a.B/C" does not belong to the service "shop.Cart"'];
        yield 'UnsupportedRequestException' => [static fn(): GrpcException => UnsupportedRequestException::notAGrpcRequest(), GrpcCode::NotAGrpcRequest, Configuration::class, GrpcException::class, 'GrpcRequest objects only'];
    }

    /**
     * @param \Closure(): GrpcException $build
     * @param class-string               $family
     * @param class-string               $catch the 5.x name a catch keeps using
     */
    #[Test]
    #[DataProvider('failures')]
    public function eachFailureCarriesItsCodeFamilyAndPrefixedMessage(\Closure $build, GrpcCode $code, string $family, string $catch, string $message): void
    {
        $failure = $build();

        self::assertInstanceOf($family, $failure);
        self::assertInstanceOf($catch, $failure);
        self::assertSame($code->value, $failure->getCode());
        self::assertSame($code, $failure->errorCode);
        self::assertStringStartsWith('[GRPC_' . $code->value . '] ', $failure->getMessage());
        self::assertStringContainsString($message, $failure->getMessage());
    }

    #[Test]
    public function everyCodeHasItsClassAndSitsInTheGrpcBlock(): void
    {
        $used = array_map(static fn(array $row): GrpcCode => $row[1], iterator_to_array(self::failures()));

        self::assertEqualsCanonicalizing(GrpcCode::cases(), array_values($used), 'one class per code, no orphan codes');
        self::assertSame('GRPC', GrpcCode::prefix());
        self::assertEquals(new CodeBlock(1900, 1999), GrpcCode::block());

        foreach (GrpcCode::cases() as $code) {
            self::assertTrue(GrpcCode::block()->contains($code->value), $code->name);
        }
    }

    #[Test]
    public function failuresCarryTheStatusTheClientReceives(): void
    {
        $status = Status::permissionDenied('Not your cart');
        $frames = [MessageTooLargeException::aboveLimit(), InvalidCompressedFlagException::notZeroOrOne()];

        self::assertSame($status, StatusException::failed($status)->status);
        self::assertSame([StatusCode::ResourceExhausted, StatusCode::Internal], array_map(static fn(FrameException $frame): StatusCode => $frame->status, $frames));
    }

    #[Test]
    public function quotedIdentifiersCannotBreakTheLogLine(): void
    {
        $message = DuplicateServiceException::registered("x\r\nInjected: 1")->getMessage();

        self::assertStringNotContainsString("\n", $message);
        self::assertStringContainsString('"x\\r\\nInjected: 1"', $message);
    }
}
