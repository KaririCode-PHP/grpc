<?php

declare(strict_types=1);

namespace KaririCode\Grpc\Tests\Unit\Exception;

use KaririCode\Contract\Exception\Configuration;
use KaririCode\Contract\Exception\Protocol;
use KaririCode\Contract\Exception\Runtime;
use KaririCode\Contract\Exception\Validation;
use KaririCode\Grpc\Core\Message\Status;
use KaririCode\Grpc\Exception\DuplicateMethodException;
use KaririCode\Grpc\Exception\DuplicateServiceException;
use KaririCode\Grpc\Exception\ForeignMethodException;
use KaririCode\Grpc\Exception\GrpcCode;
use KaririCode\Grpc\Exception\GrpcException;
use KaririCode\Grpc\Exception\InvalidCompressedFlagException;
use KaririCode\Grpc\Exception\InvalidDescriptorMethodException;
use KaririCode\Grpc\Exception\InvalidDescriptorServiceException;
use KaririCode\Grpc\Exception\InvalidLimitException;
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
use ReflectionProperty;

/**
 * Each named constructor of each final exception: its code, its family,
 * its message and its typed data (KaririCode Specification 4.8.1 §8.4,
 * ADR-008). A message states the rule and repeats no value it was given
 * (E-047).
 */
#[CoversClass(StatusException::class)]
#[CoversClass(InvalidMetadataKeyException::class)]
#[CoversClass(ReservedMetadataKeyException::class)]
#[CoversClass(InvalidMetadataValueException::class)]
#[CoversClass(InvalidServiceNameException::class)]
#[CoversClass(InvalidMethodNameException::class)]
#[CoversClass(InvalidPathException::class)]
#[CoversClass(InvalidPeerException::class)]
#[CoversClass(InvalidTimeoutException::class)]
#[CoversClass(MalformedJsonException::class)]
#[CoversClass(JsonNotAnObjectException::class)]
#[CoversClass(UnencodableJsonException::class)]
#[CoversClass(MessageTooLargeException::class)]
#[CoversClass(InvalidCompressedFlagException::class)]
#[CoversClass(InvalidLimitException::class)]
#[CoversClass(InvalidDescriptorServiceException::class)]
#[CoversClass(InvalidDescriptorMethodException::class)]
#[CoversClass(DuplicateServiceException::class)]
#[CoversClass(DuplicateMethodException::class)]
#[CoversClass(ForeignMethodException::class)]
#[CoversClass(UnsupportedRequestException::class)]
#[CoversClass(GrpcCode::class)]
final class NamedConstructorsTest extends TestCase
{
    /** @return iterable<string, array{\Closure(): GrpcException, GrpcCode, class-string, string, array<string, mixed>}> */
    public static function constructors(): iterable
    {
        yield 'StatusException::failed' => [static fn(): GrpcException => StatusException::failed(status: Status::notFound()), GrpcCode::CallFailed, Runtime::class, '[GRPC_1900] The call failed with status "NotFound".', []];
        yield 'InvalidMetadataKeyException::malformed' => [static fn(): GrpcException => InvalidMetadataKeyException::malformed(), GrpcCode::InvalidMetadataKey, Validation::class, '[GRPC_1910] A metadata key is one or more of 0-9, a-z, "_", "-" and ".".', []];
        yield 'ReservedMetadataKeyException::grpcPrefix' => [static fn(): GrpcException => ReservedMetadataKeyException::grpcPrefix(), GrpcCode::ReservedMetadataKey, Validation::class, '[GRPC_1911] Metadata keys that start with "grpc-" are reserved for the protocol.', []];
        yield 'InvalidMetadataValueException::notPrintableAscii' => [static fn(): GrpcException => InvalidMetadataValueException::notPrintableAscii(), GrpcCode::InvalidMetadataValue, Validation::class, '[GRPC_1912] An ASCII metadata value holds space and printable ASCII only; binary values use a key ending in "-bin".', []];
        yield 'InvalidServiceNameException::malformed' => [static fn(): GrpcException => InvalidServiceNameException::malformed(), GrpcCode::InvalidServiceName, Validation::class, '[GRPC_1913] A service name is dot-separated identifiers, such as "shop.Cart".', []];
        yield 'InvalidMethodNameException::malformed' => [static fn(): GrpcException => InvalidMethodNameException::malformed(), GrpcCode::InvalidMethodName, Validation::class, '[GRPC_1914] A method name is one identifier, such as "AddItem".', []];
        yield 'InvalidPathException::malformed' => [static fn(): GrpcException => InvalidPathException::malformed(), GrpcCode::InvalidPath, Validation::class, '[GRPC_1915] A gRPC :path is "/" service "/" method.', []];
        yield 'InvalidPeerException::notAnAddress' => [static fn(): GrpcException => InvalidPeerException::notAnAddress(), GrpcCode::InvalidPeer, Configuration::class, '[GRPC_1916] The peer is an IPv4 or IPv6 address without a port, or empty.', []];
        yield 'InvalidTimeoutException::malformed' => [static fn(): GrpcException => InvalidTimeoutException::malformed(), GrpcCode::InvalidTimeout, Validation::class, '[GRPC_1917] A grpc-timeout is one to eight digits and a unit: H, M, S, m, u or n.', []];
        yield 'MalformedJsonException::inMessage' => [static fn(): GrpcException => MalformedJsonException::inMessage(), GrpcCode::MalformedJson, Validation::class, '[GRPC_1918] The message is not valid JSON.', []];
        yield 'JsonNotAnObjectException::inMessage' => [static fn(): GrpcException => JsonNotAnObjectException::inMessage(), GrpcCode::JsonNotAnObject, Validation::class, '[GRPC_1919] A JSON message is an object.', []];
        yield 'UnencodableJsonException::forMessage' => [static fn(): GrpcException => UnencodableJsonException::forMessage(), GrpcCode::UnencodableJson, Configuration::class, '[GRPC_1920] The message cannot be encoded as JSON: invalid UTF-8, a non-finite number or too deep.', []];
        yield 'MessageTooLargeException::aboveLimit' => [static fn(): GrpcException => MessageTooLargeException::aboveLimit(), GrpcCode::MessageTooLarge, Protocol::class, '[GRPC_1930] The message is longer than the receive limit.', []];
        yield 'InvalidCompressedFlagException::notZeroOrOne' => [static fn(): GrpcException => InvalidCompressedFlagException::notZeroOrOne(), GrpcCode::InvalidCompressedFlag, Protocol::class, '[GRPC_1931] The compressed flag of a message is 0 or 1.', []];
        yield 'InvalidLimitException::belowOne' => [static fn(): GrpcException => InvalidLimitException::belowOne(limit: 'maxMessageSize'), GrpcCode::NonPositiveLimit, Configuration::class, '[GRPC_1940] The limit "maxMessageSize" must be at least 1.', ['limit' => 'maxMessageSize']];
        yield 'InvalidDescriptorServiceException::malformed' => [static fn(): GrpcException => InvalidDescriptorServiceException::malformed(service: 'shop.Orders'), GrpcCode::InvalidDescriptorService, Configuration::class, '[GRPC_1941] The service name "shop.Orders" is not dot-separated identifiers.', ['service' => 'shop.Orders']];
        yield 'InvalidDescriptorMethodException::malformed' => [static fn(): GrpcException => InvalidDescriptorMethodException::malformed(method: 'Add Item'), GrpcCode::InvalidDescriptorMethod, Configuration::class, '[GRPC_1942] The method name "Add Item" is not one identifier.', ['method' => 'Add Item']];
        yield 'DuplicateServiceException::registered' => [static fn(): GrpcException => DuplicateServiceException::registered(service: 'shop.Orders'), GrpcCode::DuplicateService, Configuration::class, '[GRPC_1943] The service "shop.Orders" is already registered.', ['service' => 'shop.Orders']];
        yield 'DuplicateMethodException::describedTwice' => [static fn(): GrpcException => DuplicateMethodException::describedTwice(path: '/shop.Cart/AddItem'), GrpcCode::DuplicateMethod, Configuration::class, '[GRPC_1944] The method "/shop.Cart/AddItem" is described twice.', ['path' => '/shop.Cart/AddItem']];
        yield 'ForeignMethodException::ofAnotherService' => [static fn(): GrpcException => ForeignMethodException::ofAnotherService(path: '/shop.Cart/AddItem', service: 'shop.Orders'), GrpcCode::ForeignMethod, Configuration::class, '[GRPC_1945] The method "/shop.Cart/AddItem" does not belong to the service "shop.Orders".', ['path' => '/shop.Cart/AddItem', 'service' => 'shop.Orders']];
        yield 'UnsupportedRequestException::notAGrpcRequest' => [static fn(): GrpcException => UnsupportedRequestException::notAGrpcRequest(), GrpcCode::NotAGrpcRequest, Configuration::class, '[GRPC_1950] GrpcNormalizer normalizes GrpcRequest objects only.', []];
    }

    /**
     * @param \Closure(): GrpcException $build
     * @param class-string $family
     * @param array<string, mixed> $data
     */
    #[Test]
    #[DataProvider('constructors')]
    public function eachNamedConstructorCarriesItsCodeFamilyMessageAndData(\Closure $build, GrpcCode $code, string $family, string $message, array $data): void
    {
        $exception = $build();

        self::assertInstanceOf($family, $exception);
        self::assertSame($code, $exception->errorCode);
        self::assertSame($code->value, $exception->getCode());
        self::assertSame($message, $exception->getMessage());

        foreach ($data as $property => $value) {
            self::assertSame($value, (new ReflectionProperty($exception, $property))->getValue($exception), $property);
        }
    }
}
