<?php

declare(strict_types=1);

namespace KaririCode\Grpc\Exception;

use KaririCode\Exception\ConfigurationException;

// ── Exception: InvalidPeerException ──────────────────────────────────
// A peer address of the wrong form (code 1916).
// ─────────────────────────────────────────────────────────────────────

/**
 * A peer that is not an IPv4 or IPv6 address without a port. The transport
 * sets the peer from the connection, so the code of the transport fixes it
 * (E-076). The address is not repeated.
 *
 * One final class per failure (KaririCode Specification 4.8.1 §8.4,
 * ADR-008): a kariricode/contract Configuration failure, code GRPC_1916
 * (GrpcCode::InvalidPeer). Its private constructor fixes the code; each
 * named constructor states one rule. It implements
 * InvalidMessageException, so a catch of that name takes it with the other
 * failures of its block.
 *
 * Preconditions: built only by its named constructors; a message states
 * the rule and never repeats a value a client supplied (E-047).
 *
 * Thread-safety: an exception, created per failure.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Grpc\Core\Message\GrpcRequest;
 * use KaririCode\Grpc\Exception\GrpcCode;
 * use KaririCode\Grpc\Exception\InvalidPeerException;
 *
 * $request = GrpcRequest::fromPath('/shop.Cart/AddItem');
 * try {
 *     $request->withPeer('10.0.0.7:51234');   // the address comes without the port
 * } catch (InvalidPeerException $e) {
 *     $refused = $e;
 * }
 * assert(isset($refused));
 * assert($refused->errorCode === GrpcCode::InvalidPeer);
 * ```
 *
 * References: ADR-005; KaririCode Specification 4.8.1 §8.4; ADR-003,
 * ADR-008.
 *
 * @see https://github.com/KaririCode-PHP/exception/blob/main/CODE-BLOCKS.md
 *
 * @api
 */
final class InvalidPeerException extends ConfigurationException implements InvalidMessageException
{
    private function __construct(string $message)
    {
        parent::__construct(errorCode: GrpcCode::InvalidPeer, message: $message);
    }

    public static function notAnAddress(): self
    {
        return new self('The peer is an IPv4 or IPv6 address without a port, or empty.');
    }
}
