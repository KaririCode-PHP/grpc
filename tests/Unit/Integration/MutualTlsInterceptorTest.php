<?php

declare(strict_types=1);

namespace KaririCode\Grpc\Tests\Unit\Integration;

use KaririCode\Grpc\Core\Message\GrpcRequest;
use KaririCode\Grpc\Core\Message\GrpcResponse;
use KaririCode\Grpc\Core\Message\Metadata;
use KaririCode\Grpc\Enum\ProxyCertificateKey;
use KaririCode\Grpc\Enum\StatusCode;
use KaririCode\Grpc\Integration\ForwardedClientCertificate;
use KaririCode\Grpc\Integration\MutualTlsInterceptor;
use KaririCode\Grpc\Tests\Support\FixedClock;
use KaririCode\Grpc\Tests\Support\TestCertificate;
use KaririCode\Http\Core\Security\ClientCertificate;
use KaririCode\Http\Core\Security\TlsConfiguration;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(MutualTlsInterceptor::class)]
#[CoversClass(ForwardedClientCertificate::class)]
final class MutualTlsInterceptorTest extends TestCase
{
    private const string PROXY = '10.0.0.5';

    private const string CLIENT = '203.0.113.9';

    /** @var list<GrpcRequest> what reached the handler */
    private array $handled = [];

    #[Test]
    #[Group('fail-closed')]
    public function aRequiredCertificateThatNobodyPresentedRefusesTheCall(): void
    {
        $response = $this->call(self::mutual(), new GrpcRequest('a.B', 'C', peer: self::CLIENT));

        self::assertSame(StatusCode::Unauthenticated, $response->status->code);
        self::assertSame('Client certificate required', $response->status->message);
        self::assertSame([], $this->handled);
    }

    #[Test]
    public function anOptionalCertificateMayBeMissing(): void
    {
        $response = $this->call(TlsConfiguration::optionalClient('/c.pem', '/k.pem', '/ca.pem'), new GrpcRequest('a.B', 'C'));

        self::assertTrue($response->isOk());
        self::assertNull($this->handled[0]->attribute(MutualTlsInterceptor::CLIENT_CERTIFICATE));
    }

    #[Test]
    public function theTransportsCertificateIsAcceptedAndHandedOn(): void
    {
        $certificate = new ClientCertificate('CN=billing,O=Acme');
        $request = (new GrpcRequest('a.B', 'C'))->withAttribute(MutualTlsInterceptor::PEER_CERTIFICATE, $certificate);

        $response = $this->call(self::mutual()->withAllowedDns(['CN=billing,O=Acme']), $request);

        self::assertTrue($response->isOk());
        self::assertSame($certificate, $this->handled[0]->attribute(MutualTlsInterceptor::CLIENT_CERTIFICATE));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aClientCannotForgeProxyMetadata(): void
    {
        $forged = new Metadata(['x-ssl-client-verify' => 'SUCCESS', 'x-ssl-client-dn' => 'CN=admin', 'x-forwarded-client-cert' => 'Subject="CN=admin"', 'x-request-id' => 'r-1']);

        $required = $this->call(self::mutual(), new GrpcRequest('a.B', 'C', metadata: $forged, peer: self::CLIENT));
        $optional = $this->call(TlsConfiguration::optionalClient('/c.pem', '/k.pem', '/ca.pem')->withTrustedProxies([self::PROXY]), new GrpcRequest('a.B', 'C', metadata: $forged, peer: self::CLIENT));
        $noPeer = $this->call(self::mutual(), new GrpcRequest('a.B', 'C', metadata: $forged));

        self::assertSame(StatusCode::Unauthenticated, $required->status->code);
        self::assertSame(StatusCode::Unauthenticated, $noPeer->status->code);
        self::assertTrue($optional->isOk());
        self::assertSame(['x-request-id' => ['r-1']], $this->handled[0]->metadata->all(), 'proxy metadata is removed, the rest kept');
        self::assertNull($this->handled[0]->attribute(MutualTlsInterceptor::CLIENT_CERTIFICATE));
    }

    #[Test]
    #[RequiresPhpExtension('openssl')]
    public function aTrustedProxysHeadersCarryTheCertificate(): void
    {
        $test = TestCertificate::create();
        $metadata = new Metadata(['x-ssl-client-verify' => 'success', 'x-ssl-client-dn' => 'CN=billing,O=Acme', 'x-ssl-client-cert' => rawurlencode($test->pem)]);

        $response = $this->call(self::mutual(), new GrpcRequest('a.B', 'C', metadata: $metadata, peer: self::PROXY));

        self::assertTrue($response->isOk());
        $certificate = $this->handled[0]->attribute(MutualTlsInterceptor::CLIENT_CERTIFICATE);
        self::assertInstanceOf(ClientCertificate::class, $certificate);
        self::assertSame('billing', $certificate->commonName());
        self::assertSame($test->fingerprint, $certificate->fingerprint, 'computed from the forwarded certificate');
        self::assertSame('SUCCESS', strtoupper((string) $this->handled[0]->metadata->get('x-ssl-client-verify')), 'a trusted proxy keeps its metadata');
    }

    #[Test]
    #[Group('fail-closed')]
    public function aTrustedProxyThatForwardsNoCertificateMeansNone(): void
    {
        $request = new GrpcRequest('a.B', 'C', metadata: new Metadata(['x-request-id' => 'r-1']), peer: self::PROXY);

        $required = $this->call(self::mutual(), $request);
        $optional = $this->call(TlsConfiguration::optionalClient('/c.pem', '/k.pem', '/ca.pem')->withTrustedProxies([self::PROXY]), $request);

        self::assertSame('Client certificate required', $required->status->message);
        self::assertTrue($optional->isOk());
        self::assertNull($this->handled[0]->attribute(MutualTlsInterceptor::CLIENT_CERTIFICATE));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aProxyThatReportsAFailedVerificationRefusesTheCall(): void
    {
        $failed = $this->call(self::mutual(), new GrpcRequest('a.B', 'C', metadata: new Metadata(['x-ssl-client-verify' => 'FAILED:certificate has expired']), peer: self::PROXY));
        $none = $this->call(self::mutual(), new GrpcRequest('a.B', 'C', metadata: new Metadata(['x-ssl-client-verify' => 'NONE']), peer: self::PROXY));

        self::assertSame(StatusCode::Unauthenticated, $failed->status->code);
        self::assertSame('Client certificate verification failed', $failed->status->message);
        self::assertSame('Client certificate required', $none->status->message, 'NONE means no certificate');
        self::assertSame([], $this->handled);
    }

    #[Test]
    public function aTrustedEnvoyForwardsOneElement(): void
    {
        $xfcc = 'By=spiffe://shop/api;Hash=0a1b;Subject="CN=billing,O=Acme"';

        $response = $this->call(self::mutual(), new GrpcRequest('a.B', 'C', metadata: new Metadata(['x-forwarded-client-cert' => $xfcc]), peer: self::PROXY));

        self::assertTrue($response->isOk());
        $certificate = $this->handled[0]->attribute(MutualTlsInterceptor::CLIENT_CERTIFICATE);
        self::assertInstanceOf(ClientCertificate::class, $certificate);
        self::assertSame('CN=billing,O=Acme', $certificate->subjectDn);
        self::assertSame('0a1b', $certificate->fingerprint);
    }

    #[Test]
    #[Group('fail-closed')]
    public function anAmbiguousOrMalformedForwardedCertificateRefusesTheCall(): void
    {
        foreach (['Hash=aa;Subject="CN=a",Hash=bb;Subject="CN=b"', 'Subject="CN=a'] as $xfcc) {
            $response = $this->call(TlsConfiguration::optionalClient('/c.pem', '/k.pem', '/ca.pem')->withTrustedProxies([self::PROXY]), new GrpcRequest('a.B', 'C', metadata: new Metadata(['x-forwarded-client-cert' => $xfcc]), peer: self::PROXY));

            self::assertSame(StatusCode::Unauthenticated, $response->status->code, $xfcc);
            self::assertSame('Forwarded client certificate is malformed or ambiguous', $response->status->message);
        }

        self::assertSame([], $this->handled);
    }

    /**
     * @return iterable<string, array{array<string, string|list<string>>}>
     */
    public static function ambiguousProxyMetadata(): iterable
    {
        $xfcc = 'Subject="CN=billing,O=Acme"';

        yield 'both formats' => [['x-ssl-client-verify' => 'SUCCESS', 'x-ssl-client-dn' => 'CN=guest,O=Acme', 'x-forwarded-client-cert' => $xfcc]];
        yield 'both formats, no certificate verified' => [['x-ssl-client-verify' => 'NONE', 'x-forwarded-client-cert' => $xfcc]];
        yield 'both formats, only a subject beside it' => [['x-client-dn' => 'CN=guest,O=Acme', 'x-forwarded-client-cert' => $xfcc]];
        yield 'two forwarded headers' => [['x-forwarded-client-cert' => [$xfcc, 'Subject="CN=guest,O=Acme"']]];
        yield 'two verifications' => [['x-ssl-client-verify' => ['SUCCESS', 'FAILED'], 'x-ssl-client-dn' => 'CN=billing,O=Acme']];
        yield 'two subjects' => [['x-ssl-client-verify' => 'SUCCESS', 'x-ssl-client-dn' => ['CN=billing,O=Acme', 'CN=guest,O=Acme']]];
        yield 'two subjects in one element' => [['x-forwarded-client-cert' => 'Subject="CN=guest,O=Acme";' . $xfcc]];
    }

    /**
     * @param array<string, string|list<string>> $metadata
     */
    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('ambiguousProxyMetadata')]
    public function ambiguousProxyMetadataRefusesTheCall(array $metadata): void
    {
        $config = TlsConfiguration::optionalClient('/c.pem', '/k.pem', '/ca.pem')->withTrustedProxies([self::PROXY]);

        $response = $this->call($config, new GrpcRequest('a.B', 'C', metadata: new Metadata($metadata), peer: self::PROXY));

        self::assertSame(StatusCode::Unauthenticated, $response->status->code);
        self::assertSame('Forwarded client certificate is malformed or ambiguous', $response->status->message);
        self::assertSame([], $this->handled);
    }

    #[Test]
    #[Group('fail-closed')]
    #[RequiresPhpExtension('openssl')]
    public function aCertificateOutsideItsValidityPeriodIsRefused(): void
    {
        $pem = rawurlencode(TestCertificate::create()->pem);
        $request = new GrpcRequest('a.B', 'C', metadata: new Metadata(['x-forwarded-client-cert' => 'Cert="' . $pem . '"']), peer: self::PROXY);

        $expired = $this->call(self::mutual(), $request, new FixedClock('2100-01-01'));
        $notYetValid = $this->call(self::mutual(), $request, new FixedClock('2000-01-01'));
        $valid = $this->call(self::mutual(), $request, new FixedClock('now'));

        self::assertSame('Client certificate is expired or not yet valid', $expired->status->message);
        self::assertSame('Client certificate is expired or not yet valid', $notYetValid->status->message);
        self::assertTrue($valid->isOk());
    }

    #[Test]
    #[Group('fail-closed')]
    public function aCertificateOutsideTheAllowedDnsIsDenied(): void
    {
        $request = (new GrpcRequest('a.B', 'C'))->withAttribute(MutualTlsInterceptor::PEER_CERTIFICATE, new ClientCertificate('CN=intruder,O=Elsewhere'));

        $response = $this->call(self::mutual()->withAllowedDns(['CN=billing,O=Acme']), $request);

        self::assertSame(StatusCode::PermissionDenied, $response->status->code);
        self::assertSame('Client certificate is not authorized', $response->status->message);
    }

    #[Test]
    #[Group('fail-closed')]
    public function pinningRefusesUnpinnedCertificatesAndThoseWithoutFingerprint(): void
    {
        $digest = hash('sha256', 'the certificate of billing');
        $config = self::mutual()->withTrustedFingerprints([strtoupper(implode(':', str_split($digest, 2)))]);
        $pinned = new ClientCertificate('CN=billing', fingerprint: $digest);
        $other = new ClientCertificate('CN=billing', fingerprint: hash('sha256', 'another certificate'));
        $none = new ClientCertificate('CN=billing');

        self::assertTrue($this->call($config, self::verified($pinned))->isOk());
        self::assertSame('Client certificate is not pinned', $this->call($config, self::verified($other))->status->message);
        self::assertSame('Client certificate is not pinned', $this->call($config, self::verified($none))->status->message);
    }

    /** A proxy that passes x-ssl-client-sha256 on as the client sent it gives nobody a pinned identity. */
    #[Test]
    #[Group('fail-closed')]
    #[RequiresPhpExtension('openssl')]
    public function aPinIsComparedWithTheForwardedCertificateAndNotWithTheDigestBesideIt(): void
    {
        $pinned = TestCertificate::create();
        $other = TestCertificate::create();
        $config = self::mutual()->withTrustedFingerprints([$pinned->fingerprint]);
        $forwarded = static fn(TestCertificate $certificate): GrpcRequest => new GrpcRequest('a.B', 'C', metadata: new Metadata([
            'x-ssl-client-verify' => 'SUCCESS',
            'x-ssl-client-dn' => 'CN=billing',
            'x-ssl-client-cert' => rawurlencode($certificate->pem),
            'x-ssl-client-sha256' => $pinned->fingerprint,
        ]), peer: self::PROXY);

        self::assertTrue($this->call($config, $forwarded($pinned))->isOk());
        self::assertSame('Client certificate is not pinned', $this->call($config, $forwarded($other))->status->message);
    }

    /** Envoy documents Hash as the SHA-256 digest of the certificate, so it is compared with the pins as it is. */
    #[Test]
    #[Group('fail-closed')]
    public function aPinMatchesTheHashThatEnvoyComputes(): void
    {
        $digest = hash('sha256', 'the certificate of billing');
        $config = self::mutual()->withTrustedFingerprints([$digest]);
        $forwarded = static fn(string $hash): GrpcRequest => new GrpcRequest('a.B', 'C', metadata: new Metadata(['x-forwarded-client-cert' => 'Hash=' . $hash . ';Subject="CN=billing"']), peer: self::PROXY);

        self::assertTrue($this->call($config, $forwarded($digest))->isOk());
        self::assertSame('Client certificate is not pinned', $this->call($config, $forwarded(hash('sha256', 'another certificate')))->status->message);
        self::assertSame('Client certificate is not pinned', $this->call($config, $forwarded(sha1('the certificate of billing')))->status->message);
    }

    #[Test]
    public function theTransportsCertificateWinsOverProxyMetadata(): void
    {
        $certificate = new ClientCertificate('CN=billing');
        $request = (new GrpcRequest('a.B', 'C', metadata: new Metadata(['x-ssl-client-verify' => 'FAILED', 'x-ssl-client-dn' => 'CN=admin']), peer: self::PROXY))
            ->withAttribute(MutualTlsInterceptor::PEER_CERTIFICATE, $certificate);

        $response = $this->call(self::mutual(), $request);

        self::assertTrue($response->isOk());
        self::assertSame($certificate, $this->handled[0]->attribute(MutualTlsInterceptor::CLIENT_CERTIFICATE));
        self::assertFalse($this->handled[0]->metadata->has('x-ssl-client-dn'));
    }

    #[Test]
    #[Group('fail-closed')]
    public function anEmptyCertificateCountsAsNone(): void
    {
        $request = (new GrpcRequest('a.B', 'C'))->withAttribute(MutualTlsInterceptor::PEER_CERTIFICATE, new ClientCertificate(''));

        self::assertSame('Client certificate required', $this->call(self::mutual(), $request)->status->message);
        self::assertTrue($this->call(TlsConfiguration::optionalClient('/c.pem', '/k.pem', '/ca.pem'), $request)->isOk());
        self::assertNull($this->handled[0]->attribute(MutualTlsInterceptor::CLIENT_CERTIFICATE));
    }

    /** @param list<ProxyCertificateKey>|null $proxyKeys */
    private function call(TlsConfiguration $config, GrpcRequest $request, FixedClock $clock = new FixedClock('2026-11-27 12:00:00'), ?array $proxyKeys = null): GrpcResponse
    {
        return (new MutualTlsInterceptor(config: $config, clock: $clock, proxyKeys: $proxyKeys))->intercept($request, function (GrpcRequest $request): GrpcResponse {
            $this->handled[] = $request;

            return GrpcResponse::ok();
        });
    }

    private static function mutual(): TlsConfiguration
    {
        return TlsConfiguration::mutual('/c.pem', '/k.pem', '/ca.pem')->withTrustedProxies([self::PROXY]);
    }

    private static function verified(ClientCertificate $certificate): GrpcRequest
    {
        return (new GrpcRequest('a.B', 'C'))->withAttribute(MutualTlsInterceptor::PEER_CERTIFICATE, $certificate);
    }

    /** nginx does not know Envoy's header and passes on the client's: named keys make it count for nothing. */
    #[Test]
    #[Group('fail-closed')]
    public function onlyTheKeysOfTheNamedFormatAreReadAndAllOthersAreRemoved(): void
    {
        $nginx = [ProxyCertificateKey::Verify, ProxyCertificateKey::Subject];
        $metadata = new Metadata([
            'x-ssl-client-verify' => 'SUCCESS',
            'x-ssl-client-dn' => 'CN=billing,O=Acme',
            'x-ssl-client-sha256' => 'forged by the client',
            'x-forwarded-client-cert' => 'Subject="CN=admin,O=Acme"',
            'x-request-id' => 'req-42',
        ]);
        $request = new GrpcRequest('a.B', 'C', metadata: $metadata, peer: self::PROXY);

        $ambiguous = $this->call(self::mutual(), $request);
        $served = $this->call(self::mutual(), $request, proxyKeys: $nginx);

        self::assertSame('Forwarded client certificate is malformed or ambiguous', $ambiguous->status->message, 'without the option the proxy has to remove the key');
        self::assertTrue($served->isOk());
        self::assertCount(1, $this->handled);
        $certificate = $this->handled[0]->attribute(MutualTlsInterceptor::CLIENT_CERTIFICATE);
        self::assertInstanceOf(ClientCertificate::class, $certificate);
        self::assertSame(['CN=billing,O=Acme', ''], [$certificate->subjectDn, $certificate->fingerprint]);
        $left = $this->handled[0]->metadata;
        self::assertSame([true, true, true, false, false], array_map($left->has(...), ['x-request-id', 'x-ssl-client-verify', 'x-ssl-client-dn', 'x-ssl-client-sha256', 'x-forwarded-client-cert']));
    }

    #[Test]
    #[Group('fail-closed')]
    public function aKeyThatTheProxyDoesNotWriteIsNoCertificate(): void
    {
        $request = new GrpcRequest('a.B', 'C', metadata: new Metadata(['x-ssl-client-verify' => 'SUCCESS', 'x-ssl-client-dn' => 'CN=admin']), peer: self::PROXY);

        foreach ([[ProxyCertificateKey::Envoy], []] as $keys) {
            self::assertSame('Client certificate required', $this->call(self::mutual(), $request, proxyKeys: $keys)->status->message);
        }

        self::assertSame([], $this->handled);
    }

    /** @return iterable<string, array{string, bool}> an entry of the allow-list, and whether it lets the certificate in */
    public static function allowedSubjects(): iterable
    {
        yield 'as RFC 4514 writes it' => ['CN=billing,O=Acme,C=BR', true];
        yield 'in the order of the certificate, as 6.1 read it' => ['C=BR,O=Acme,CN=billing', true];
        yield 'another order' => ['O=Acme,CN=billing,C=BR', false];
        yield 'another name' => ['CN=admin,O=Acme,C=BR', false];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('allowedSubjects')]
    #[RequiresPhpExtension('openssl')]
    public function oneFormOfTheSubjectWorksForThePemAndForTheTransport(string $allowed, bool $letIn): void
    {
        $test = TestCertificate::create(['countryName' => 'BR', 'organizationName' => 'Acme', 'commonName' => 'billing']);
        $config = self::mutual()->withAllowedDns([$allowed]);
        $forwarded = new GrpcRequest('a.B', 'C', metadata: new Metadata(['x-forwarded-client-cert' => 'Cert="' . rawurlencode($test->pem) . '"']), peer: self::PROXY);
        $direct = self::verified(ClientCertificate::fromOpenSslCertificate($test->certificate));

        foreach ([$forwarded, $direct] as $request) {
            self::assertSame($letIn ? StatusCode::Ok : StatusCode::PermissionDenied, $this->call($config, $request, new FixedClock('now'))->status->code);
        }
    }
}
