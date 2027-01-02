<?php

declare(strict_types=1);

namespace KaririCode\Grpc\Enum;

/**
 * The metadata keys that MutualTlsInterceptor reads from a trusted proxy.
 * An application names the ones that its proxy writes, and the interceptor
 * removes all others, so a key that the proxy does not know, and passes on
 * from the client, counts for nothing:
 *
 * - Envoy writes one key, Envoy.
 * - nginx, Apache and HAProxy write the keys that their configuration sets:
 *   Verify, and with it the subject and the PEM. Fingerprints that are
 *   pinned need the PEM, Certificate: kariricode/http 7 computes the
 *   fingerprint and does not read Sha256 or Fingerprint, which 6.x does
 *   when there is no PEM.
 *
 * ARFA 1.3: P4 (the formats of proxies as a domain value). Spec V4.3.3:
 * string-backed enum; the value is the key.
 *
 * Preconditions: none.
 *
 * Thread-safety: immutable.
 *
 * Side effects: none.
 *
 * Example:
 *
 * ```php
 * use KaririCode\Grpc\Enum\ProxyCertificateKey;
 *
 * $nginx = [ProxyCertificateKey::Verify, ProxyCertificateKey::Subject, ProxyCertificateKey::Certificate];
 *
 * assert(array_column($nginx, 'value') === ['x-ssl-client-verify', 'x-ssl-client-dn', 'x-ssl-client-cert']);
 * ```
 *
 * References: ADR-005; Envoy, x-forwarded-client-cert; nginx,
 * ngx_http_ssl_module, embedded variables.
 *
 * @see https://nginx.org/en/docs/http/ngx_http_ssl_module.html#variables
 *
 * @api
 */
enum ProxyCertificateKey: string
{
    case Envoy = 'x-forwarded-client-cert';
    case Verify = 'x-ssl-client-verify';
    case Subject = 'x-ssl-client-dn';
    case SubjectOfOthers = 'x-client-dn';
    case Issuer = 'x-ssl-client-issuer';
    case IssuerOfOthers = 'x-client-issuer-dn';
    case Serial = 'x-ssl-client-serial';
    case Sha256 = 'x-ssl-client-sha256';
    case Fingerprint = 'x-ssl-client-fingerprint';
    case Certificate = 'x-ssl-client-cert';
    case NotBefore = 'x-ssl-client-notbefore';
    case NotAfter = 'x-ssl-client-notafter';
}
