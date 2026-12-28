<?php

declare(strict_types=1);

namespace KaririCode\Grpc\Exception;

// ── Exception: InvalidMessageException ───────────────────────────────
// A value that breaks a rule of gRPC or of the JSON codec (codes 1910–1920).
// ─────────────────────────────────────────────────────────────────────

/**
 * A value from a client or the transport breaks a rule of gRPC over HTTP/2
 * or of the JSON codec: a metadata key or value, a reserved key, a service
 * or method name, a :path, the peer address, a grpc-timeout, or a JSON
 * message that is malformed, not an object, or cannot be encoded. Messages
 * name the rule and never the value (E-047).
 *
 * Implemented by the final failures InvalidMetadataKeyException
 * (GRPC_1910), InvalidMetadataValueException (GRPC_1912),
 * InvalidMethodNameException (GRPC_1914), InvalidPathException
 * (GRPC_1915), InvalidPeerException (GRPC_1916),
 * InvalidServiceNameException (GRPC_1913), InvalidTimeoutException
 * (GRPC_1917), JsonNotAnObjectException (GRPC_1919),
 * MalformedJsonException (GRPC_1918), ReservedMetadataKeyException
 * (GRPC_1911), UnencodableJsonException (GRPC_1920). Since 6.0.0 it is an
 * interface: each failure is its own final class (ADR-008), and a catch of
 * this name keeps working.
 *
 * Preconditions: implemented only by the final exceptions of this
 * namespace.
 *
 * Thread-safety: an interface.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Grpc\Core\Message\Metadata;
 * use KaririCode\Grpc\Exception\GrpcCode;
 * use KaririCode\Grpc\Exception\InvalidMessageException;
 *
 * try {
 *     new Metadata(['grpc-status' => '0']);
 * } catch (InvalidMessageException $e) {
 *     $refused = $e;
 * }
 * assert(isset($refused));
 * assert($refused->errorCode === GrpcCode::ReservedMetadataKey);
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4; ADR-003, ADR-008.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
interface InvalidMessageException extends GrpcException {}
