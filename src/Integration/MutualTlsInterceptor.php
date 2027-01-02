<?php

declare(strict_types=1);

namespace KaririCode\Grpc\Integration;

use KaririCode\Grpc\Contract\Interceptor;
use KaririCode\Grpc\Core\Message\GrpcRequest;
use KaririCode\Grpc\Core\Message\GrpcResponse;
use KaririCode\Grpc\Core\Message\Metadata;
use KaririCode\Grpc\Core\Message\Status;
use KaririCode\Grpc\Core\Server\SystemClock;
use KaririCode\Grpc\Enum\ProxyCertificateKey;
use KaririCode\Http\Core\Security\ClientCertificate;
use KaririCode\Http\Core\Security\TlsConfiguration;
use Psr\Clock\ClockInterface;

/**
 * Applies kariricode/http's client-certificate policy to gRPC calls. The
 * certificate counts only from two sources: the transport's own TLS layer,
 * which puts the verified ClientCertificate in the PEER_CERTIFICATE
 * attribute, or a trusted proxy (TlsConfiguration::$trustedProxies,
 * matched against the request's peer), which forwards it as Envoy's
 * x-forwarded-client-cert or as x-ssl-client-* metadata with
 * x-ssl-client-verify: SUCCESS. From anyone else that metadata is removed
 * before the call goes on, so a client cannot forge an identity. The
 * certificate must be within its validity period on the injected clock,
 * when its dates are known,
 * its subject DN allowed, and its fingerprint pinned when pins are set (a
 * certificate without fingerprint is refused). Pins are SHA-256 digests; a
 * proxy that writes x-ssl-client-* forwards the certificate itself, in
 * x-ssl-client-cert, because kariricode/http 7 computes the fingerprint and
 * reads none from a key. Handlers read the accepted certificate from the
 * CLIENT_CERTIFICATE attribute.
 *
 * ARFA 1.3: P4 (the TLS policy of kariricode/http reused). Spec V4.3.3:
 * final readonly.
 *
 * Preconditions: the transport sets the peer address; the configuration
 * lists the proxies whose metadata may be believed, and each of them writes
 * or removes every key read here on every request; a proxy that forwards
 * no validity dates refuses expired certificates itself. An XFCC header with
 * more than one element is refused: which element names the client
 * depends on the proxies' settings. A call with two values of one of these
 * keys, or with both formats, is refused for the same reason. With
 * $proxyKeys, only the keys it names are read from a trusted proxy, and all
 * others are removed first.
 *
 * withAllowedDns() takes a subject as RFC 4514 writes it, the most specific
 * attribute first ("CN=billing,O=Acme"), whatever gives the certificate. The
 * order of the certificate, which OpenSSL gives, matches as well.
 *
 * Thread-safety: immutable; safe to share.
 *
 * Side effects: none beyond the next steps.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Grpc\Core\Handler\InterceptorPipeline;
 * use KaririCode\Grpc\Core\Message\GrpcRequest;
 * use KaririCode\Grpc\Core\Message\GrpcResponse;
 * use KaririCode\Grpc\Core\Message\Metadata;
 * use KaririCode\Grpc\Enum\StatusCode;
 * use KaririCode\Grpc\Integration\MutualTlsInterceptor;
 * use KaririCode\Http\Core\Security\TlsConfiguration;
 *
 * $tls = TlsConfiguration::mutual('server.crt', 'server.key', 'ca.crt')
 *     ->withTrustedProxies(['10.0.0.0/8'])
 *     ->withAllowedDns(['CN=billing,O=Acme']);
 * $pipeline = (new InterceptorPipeline())->with(new MutualTlsInterceptor($tls));
 *
 * $forwarded = new Metadata(['x-forwarded-client-cert' => 'Hash=1f2e;Subject="CN=billing,O=Acme"']);
 * $request = GrpcRequest::fromPath('/shop.Cart/AddItem', metadata: $forwarded);
 * $whoAmI = static fn (GrpcRequest $r): GrpcResponse => GrpcResponse::ok(
 *     $r->attribute(MutualTlsInterceptor::CLIENT_CERTIFICATE)?->commonName() ?? '',
 * );
 *
 * assert($pipeline->process($request->withPeer('10.0.0.7'), $whoAmI)->message === 'billing');
 *
 * // The same header from an address that is not a trusted proxy counts for nothing.
 * $direct = $pipeline->process($request->withPeer('203.0.113.9'), $whoAmI);
 * assert($direct->status->code === StatusCode::Unauthenticated);
 * ```
 *
 * References: kariricode/http ClientCertificateMiddleware and its decision
 * record 007 (client-certificate trust);
 * Envoy x-forwarded-client-cert; gRPC authentication guide; ADR-005.
 *
 * @see https://grpc.io/docs/guides/auth/
 *
 * @api
 */
final readonly class MutualTlsInterceptor implements Interceptor
{
    /** Attribute the transport sets: the ClientCertificate its TLS layer verified. */
    public const string PEER_CERTIFICATE = 'kariricode.grpc.peer_certificate';

    /** Attribute this interceptor sets: the ClientCertificate it accepted. */
    public const string CLIENT_CERTIFICATE = 'kariricode.grpc.client_certificate';

    private const string AMBIGUOUS = 'Forwarded client certificate is malformed or ambiguous';

    /** @var list<string> Every key that a proxy of one format or the other writes */
    private array $keys;

    /** @var list<string> The keys that the application's proxies do not write */
    private array $foreign;

    /**
     * @param list<ProxyCertificateKey>|null $proxyKeys the keys that the trusted proxies write; null reads all of them, of
     *                                                  both formats, and the proxies then have to remove the ones they do not write
     */
    public function __construct(
        private TlsConfiguration $config,
        private ClockInterface $clock = new SystemClock(),
        ?array $proxyKeys = null,
    ) {
        $this->keys = array_column(ProxyCertificateKey::cases(), 'value');
        $this->foreign = $proxyKeys === null ? [] : array_values(array_diff($this->keys, array_column($proxyKeys, 'value')));
    }

    #[\Override]
    public function intercept(GrpcRequest $request, \Closure $next): GrpcResponse
    {
        $verified = self::certificateIn($request->attribute(self::PEER_CERTIFICATE));

        if ($verified === null && $request->peer !== '' && $this->config->isTrustedProxy($request->peer)) {
            $known = $this->foreign === [] ? $request : $request->withMetadata(self::without($this->foreign, $request->metadata));

            return $this->decide(certificate: $this->fromProxy($known->metadata), request: $known, next: $next);
        }

        return $this->decide(certificate: $verified, request: $request->withMetadata(self::without($this->keys, $request->metadata)), next: $next);
    }

    private static function certificateIn(mixed $attribute): ?ClientCertificate
    {
        return $attribute instanceof ClientCertificate ? $attribute : null;
    }

    /**
     * @param \Closure(GrpcRequest): GrpcResponse $next
     */
    private function decide(ClientCertificate|Status|null $certificate, GrpcRequest $request, \Closure $next): GrpcResponse
    {
        if ($certificate instanceof Status) {
            return GrpcResponse::error($certificate);
        }

        $refusal = $this->refusal($certificate);

        if ($refusal !== null) {
            return GrpcResponse::error($refusal);
        }

        return $certificate === null || $certificate->isEmpty() ? $next($request) : $next($request->withAttribute(self::CLIENT_CERTIFICATE, $certificate));
    }

    /** Why the call is refused, or null to go on (with the certificate, or without one when it is optional). */
    private function refusal(?ClientCertificate $certificate): ?Status
    {
        if ($certificate === null || $certificate->isEmpty()) {
            return $this->config->peerVerifyMode->requireClientCert() ? Status::unauthenticated('Client certificate required') : null;
        }

        return match (true) {
            !$certificate->isWithinValidityPeriod($this->clock->now()) => Status::unauthenticated('Client certificate is expired or not yet valid'),
            $this->config->hasFingerprintPinning() && !$this->config->isFingerprintTrusted($certificate->fingerprint) => Status::unauthenticated('Client certificate is not pinned'),
            !$this->isAllowed($certificate) => Status::permissionDenied('Client certificate is not authorized'),
            default => null,
        };
    }

    /** OpenSSL gives the subject in the order of the certificate, and an allow-list may still have that order. */
    private function isAllowed(ClientCertificate $certificate): bool
    {
        return $this->config->isDnAllowed($certificate->subjectDn)
            || ($certificate->pem !== '' && $this->config->isDnAllowed(ForwardedClientCertificate::reversed($certificate->subjectDn)));
    }

    /** The certificate a trusted proxy forwarded, null for none, or the status that refuses the call. */
    private function fromProxy(Metadata $metadata): ClientCertificate|Status|null
    {
        if ($this->isAmbiguous($metadata)) {
            return Status::unauthenticated(self::AMBIGUOUS);
        }

        $xfcc = $metadata->get('x-forwarded-client-cert');

        if ($xfcc !== null) {
            $elements = ForwardedClientCertificate::elements($xfcc);

            return $elements !== null && count($elements) === 1 ? ForwardedClientCertificate::certificate($elements[0]) : Status::unauthenticated(self::AMBIGUOUS);
        }

        $verify = strtoupper($metadata->get('x-ssl-client-verify') ?? '');

        return match ($verify) {
            'SUCCESS' => ClientCertificate::fromProxyHeaders($this->proxyHeaders($metadata)),
            '', 'NONE' => null,
            default => Status::unauthenticated('Client certificate verification failed'),
        };
    }

    /** A proxy writes one format, and each key once; anything else does not say which certificate it verified. */
    private function isAmbiguous(Metadata $metadata): bool
    {
        $present = 0;

        foreach ($this->keys as $key) {
            $values = count($metadata->getAll($key));

            if ($values > 1) {
                return true;
            }

            $present += $values;
        }

        return $present > 1 && $metadata->has('x-forwarded-client-cert');
    }

    /**
     * @return array<string, string>
     */
    private function proxyHeaders(Metadata $metadata): array
    {
        $headers = [];

        foreach ($this->keys as $key) {
            $value = $metadata->get($key);

            if ($value !== null) {
                $headers[$key] = $value;
            }
        }

        return $headers;
    }

    /** @param list<string> $keys */
    private static function without(array $keys, Metadata $metadata): Metadata
    {
        foreach ($keys as $key) {
            $metadata = $metadata->has($key) ? $metadata->withoutKey($key) : $metadata;
        }

        return $metadata;
    }
}
