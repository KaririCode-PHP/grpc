<?php

declare(strict_types=1);

namespace KaririCode\Grpc\Tests\Unit\Integration;

use KaririCode\Grpc\Integration\ForwardedClientCertificate;
use KaririCode\Grpc\Integration\Silently;
use KaririCode\Grpc\Tests\Support\TestCertificate;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(ForwardedClientCertificate::class)]
#[CoversClass(Silently::class)]
final class ForwardedClientCertificateTest extends TestCase
{
    #[Test]
    public function anElementIsReadWithQuotedValues(): void
    {
        $elements = ForwardedClientCertificate::elements('By=spiffe://cluster.local/ns/shop/sa/api;Hash=1f2e3d;Subject="CN=client-7,O=Acme\, Inc.,OU=\"ops\"";URI=;DNS=client.example');

        self::assertSame([[
            'by' => 'spiffe://cluster.local/ns/shop/sa/api',
            'hash' => '1f2e3d',
            'subject' => 'CN=client-7,O=Acme\\, Inc.,OU="ops"',
            'uri' => '',
            'dns' => 'client.example',
        ]], $elements);
    }

    #[Test]
    public function onlyQuotesAreUnescapedSoDnEscapesSurvive(): void
    {
        $elements = ForwardedClientCertificate::elements('Subject="O=a\\,CN=admin"');

        self::assertSame('O=a\\,CN=admin', $elements[0]['subject'] ?? null);
        self::assertSame('', ForwardedClientCertificate::certificate($elements[0] ?? [])->commonName(), 'the escaped comma keeps CN=admin inside O');
    }

    #[Test]
    public function elementsAreSeparatedByCommasOutsideQuotes(): void
    {
        $elements = ForwardedClientCertificate::elements('Hash=aa;Subject="CN=a,O=x",HASH=bb;SUBJECT="CN=b"');

        self::assertSame([['hash' => 'aa', 'subject' => 'CN=a,O=x'], ['hash' => 'bb', 'subject' => 'CN=b']], $elements);
    }

    #[Test]
    public function aNameThatACertificateMayHoldTwiceMayRepeat(): void
    {
        $elements = ForwardedClientCertificate::elements('By=spiffe://a;By=spiffe://b;Hash=1;URI=spiffe://c;URI=spiffe://d;DNS=x.example;DNS=y.example,Hash=2');

        self::assertSame(['1', '2'], array_column($elements ?? [], 'hash'), 'and another element has its own hash');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function malformed(): iterable
    {
        yield 'empty' => [''];
        yield 'no equals sign' => ['Hash'];
        yield 'unterminated quote' => ['Subject="CN=a'];
        yield 'text after a quoted value' => ['Subject="CN=a"x;Hash=1'];
        yield 'trailing semicolon' => ['Hash=1;'];
        yield 'trailing comma' => ['Hash=1,'];
        yield 'empty element' => ['Hash=1,,Hash=2'];
        yield 'bare quote in a value' => ['Hash=a"b'];
        yield 'key with digits' => ['Hash2=1'];
        yield 'space before a key' => ['Hash=1; Subject=x'];
        yield 'two subjects in one element' => ['Subject="CN=a";HASH=1;subject="CN=b"'];
        yield 'two hashes in one element' => ['Hash=1;Hash=2'];
        yield 'two certificates in one element' => ['Cert="a";Cert="b"'];
    }

    #[Test]
    #[Group('fail-closed')]
    #[DataProvider('malformed')]
    public function aMalformedHeaderHasNoElements(string $header): void
    {
        self::assertNull(ForwardedClientCertificate::elements($header));
    }

    #[Test]
    public function withoutAPemTheCertificateIsSubjectAndHash(): void
    {
        $certificate = ForwardedClientCertificate::certificate(['subject' => 'CN=client-7,O=Acme', 'hash' => 'AB:CD']);

        self::assertSame('CN=client-7,O=Acme', $certificate->subjectDn);
        self::assertSame('client-7', $certificate->commonName());
        self::assertSame('AB:CD', $certificate->fingerprint);
        self::assertNull($certificate->validTo);
        self::assertTrue(ForwardedClientCertificate::certificate([])->isEmpty());
    }

    #[Test]
    #[RequiresPhpExtension('openssl')]
    public function aForwardedPemGivesTheWholeCertificate(): void
    {
        $test = TestCertificate::create(['commonName' => 'pem-client']);

        $certificate = ForwardedClientCertificate::certificate(['cert' => rawurlencode($test->pem), 'subject' => 'CN=ignored', 'hash' => 'ignored']);

        self::assertSame('pem-client', $certificate->commonName());
        self::assertSame($test->fingerprint, $certificate->fingerprint);
        self::assertNotNull($certificate->validTo);
    }

    #[Test]
    public function anUnreadablePemFallsBackToSubjectAndHash(): void
    {
        error_clear_last();

        $certificate = ForwardedClientCertificate::certificate(['cert' => rawurlencode("-----BEGIN CERTIFICATE-----\nnot base64\n-----END CERTIFICATE-----"), 'subject' => 'CN=fallback', 'hash' => 'ff']);

        self::assertSame('CN=fallback', $certificate->subjectDn);
        self::assertSame('ff', $certificate->fingerprint);
        self::assertNull(error_get_last(), 'OpenSSL warnings never reach PHP');

        while (function_exists('openssl_error_string') && openssl_error_string() !== false) {
            // OpenSSL keeps its own queue of the parse error.
        }
    }

    /** Four RSA-4096 certificates are about that long, and PCRE ran out of its stack: a valid call was refused. */
    #[Test]
    public function aQuotedValueMayBeLong(): void
    {
        $chain = str_repeat('A%2B', 16_384);

        $elements = ForwardedClientCertificate::elements('Hash=ab;Chain="' . $chain . '";Subject="CN=a \"b\",O=Acme\, Inc."');

        self::assertSame([['hash' => 'ab', 'chain' => $chain, 'subject' => 'CN=a "b",O=Acme\, Inc.']], $elements);
    }

    /** An allow-list needed the subject in both orders. */
    #[Test]
    #[RequiresPhpExtension('openssl')]
    public function theSubjectHasOneFormWhetherThePemOrTheProxyGivesIt(): void
    {
        $test = TestCertificate::create(['countryName' => 'BR', 'organizationName' => 'Acme, Inc.', 'commonName' => 'billing']);

        $fromPem = ForwardedClientCertificate::certificate(['cert' => rawurlencode($test->pem)]);
        $fromText = ForwardedClientCertificate::certificate(['subject' => 'CN=billing,O=Acme\, Inc.,C=BR']);

        self::assertSame('CN=billing,O=Acme\, Inc.,C=BR', $fromPem->subjectDn);
        self::assertSame($fromPem->subjectDn, $fromText->subjectDn);
        self::assertSame($fromPem->subjectDn, $fromPem->issuerDn, 'the test certificate signs itself');
        self::assertSame(['1A2B', $test->fingerprint], [strtoupper($fromPem->serialNumber), $fromPem->fingerprint]);
        self::assertNotNull($fromPem->validFrom);
        self::assertStringContainsString('BEGIN CERTIFICATE', $fromPem->pem);
    }

    #[Test]
    public function reversingANameKeepsTheEscapesOfItsAttributes(): void
    {
        self::assertSame('OU=a\+b,CN=x\\\\,O=Acme\, Inc.,C=BR', ForwardedClientCertificate::reversed('C=BR,O=Acme\, Inc.,CN=x\\\\,OU=a\+b'));
        self::assertSame('', ForwardedClientCertificate::reversed(''));
    }
}
