<?php

declare(strict_types=1);

namespace KaririCode\Grpc\Exception;

// ── Exception: InvalidConfigurationException ─────────────────────────
// The server wired wrong (codes 1940–1945).
// ─────────────────────────────────────────────────────────────────────

/**
 * The server was wired wrong: a size limit below one byte, a method
 * descriptor or service handler with a malformed name, a service or method
 * registered twice, or a descriptor given to another service. The names in
 * messages come from the application's own code.
 *
 * Implemented by the final failures DuplicateMethodException (GRPC_1944),
 * DuplicateServiceException (GRPC_1943), ForeignMethodException
 * (GRPC_1945), InvalidDescriptorMethodException (GRPC_1942),
 * InvalidDescriptorServiceException (GRPC_1941), InvalidLimitException
 * (GRPC_1940). Since 6.0.0 it is an interface: each failure is its own
 * final class (ADR-008), and a catch of this name keeps working.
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
 * use KaririCode\Grpc\Core\Wire\MessageFramer;
 * use KaririCode\Grpc\Exception\GrpcCode;
 * use KaririCode\Grpc\Exception\InvalidConfigurationException;
 *
 * try {
 *     new MessageFramer(maxMessageSize: 0);
 * } catch (InvalidConfigurationException $e) {
 *     $refused = $e;
 * }
 * assert(isset($refused));
 * assert($refused->errorCode === GrpcCode::NonPositiveLimit);
 * ```
 *
 * References: KaririCode Specification 4.8.1 §8.4; ADR-003, ADR-008.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
interface InvalidConfigurationException extends GrpcException {}
