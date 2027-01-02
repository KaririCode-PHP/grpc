# ADR-005 — Client-Certificate Trust for gRPC Calls

**Status:** Accepted
**Date:** 2026-11-27

## Context

gRPC services often authenticate clients by mutual TLS. TLS ends either in
the process that runs the service, which then knows the verified
certificate, or in a proxy (Envoy, nginx) that forwards what it verified in
metadata. Metadata is also what every client writes freely.

The reviewed 4.0's `MutualTlsInterceptor` read x-forwarded-client-cert and
x-client-cert-dn from every client, so any client could claim any identity.
It skipped fingerprint pinning for a certificate without fingerprint, never
checked validity dates, took the first `Subject="..."` match from an XFCC
header with several elements, wrote the DN into metadata for handlers, and
imported kariricode/http without requiring it.

## Decision

- The certificate counts only from:
  - the transport, which puts the `ClientCertificate` its TLS layer
    verified into the `MutualTlsInterceptor::PEER_CERTIFICATE` attribute;
    attributes never come from the client (ADR-002);
  - a trusted proxy: the request's peer address is in
    `TlsConfiguration::$trustedProxies` (kariricode/http), and the proxy
    forwards Envoy's x-forwarded-client-cert, or x-ssl-client-* metadata
    with x-ssl-client-verify: SUCCESS (NONE or nothing means no certificate;
    anything else is a failed verification).
- For every other request the proxy metadata is removed before the call goes
  on, so neither the policy nor a handler can read a forged value.
- An XFCC header must have exactly one element; with several, which one
  names the client depends on the proxies' settings, so the call is refused.
  Values are read with the header's quoting rules, and only `\"` is
  unescaped, so DN escapes such as `O=a\,CN=admin` survive. A forwarded PEM
  (`Cert`) is read with OpenSSL, which also gives the validity dates;
  otherwise Subject and Hash are used.
- The certificate must be within its validity period on an injected PSR-20
  clock and, when fingerprints are pinned, have a pinned fingerprint (a
  certificate without one is refused): UNAUTHENTICATED otherwise. Its
  subject DN must be allowed: PERMISSION_DENIED otherwise. Without a
  certificate, a configuration that requires one answers UNAUTHENTICATED.
- Handlers read the accepted certificate from the `CLIENT_CERTIFICATE`
  attribute. kariricode/http ^4.0 is a declared dependency, imported only by
  `src/Integration`.

## Amendment — one format, one value (2026-12-28)

A trusted proxy writes one of the two formats, and each key once. Metadata that
holds both formats, two values of one key, or two subjects, hashes or
certificates in one XFCC element does not say which certificate the proxy
verified, so the call is refused, as a header with several elements is
(CWE-290; OWASP ASVS 5.0 V4.1.3). Refusing it within 6.x is an exception to
Specification 4.11.0 §32.3, made for security.

- On every request each listed proxy writes or removes all twelve keys:
  `x-forwarded-client-cert`, `x-ssl-client-verify`, `x-ssl-client-dn`,
  `x-ssl-client-issuer`, `x-ssl-client-serial`, `x-ssl-client-sha256`,
  `x-ssl-client-fingerprint`, `x-ssl-client-cert`, `x-ssl-client-notbefore`,
  `x-ssl-client-notafter`, `x-client-dn` and `x-client-issuer-dn`.
- The interceptor cannot tell which format a proxy writes, so it still reads a
  format the proxy leaves alone when that one is the only one present. An option
  that names the format is a question for a later minor version.

## Amendment — 7.0.0 (2027-01-01): the keys a proxy writes, and one form of the subject

- `MutualTlsInterceptor` takes `$proxyKeys`, a list of `Enum\ProxyCertificateKey`:
  the keys that the trusted proxies write. All others are removed before anything
  is read, so a proxy no longer has to remove the keys of a format it does not
  know. It still has to write, or remove, each key of the list on every request.
  Without the option the interceptor reads both formats, as before.
- The subject has one form, that of RFC 4514: the most specific attribute first.
  OpenSSL lists it in the order of the certificate, so a forwarded PEM gave another
  text than the `Subject` beside it, and an allow-list needed both.
  `ForwardedClientCertificate` turns the order around. The certificate of the
  transport comes from the application, which may have read it with
  `ClientCertificate::fromOpenSslCertificate()`; the allow-list therefore matches
  either order of a certificate whose PEM is known.
- The pattern of an element uses possessive quantifiers. PCRE ran out of its stack
  on a quoted value above 8,188 bytes, such as a `Chain` of four certificates, and
  the call was refused as malformed.

## Amendment — 7.0.0 (2027-01-01): kariricode/http 7 and the fingerprint

The package accepts kariricode/http 6 and 7. The policy is that package's, so what 7
refuses is refused here too:

- `TlsConfiguration` takes only SHA-256 digests as pins (1769). The
  `$ssl_client_fingerprint` of nginx is SHA-1, and matches no computed fingerprint.
- `ClientCertificate::fromProxyHeaders()` computes the fingerprint from
  `x-ssl-client-cert`. 6.x took the one in `x-ssl-client-sha256` or
  `x-ssl-client-fingerprint` when no certificate came with it. With pins, a proxy
  therefore forwards the certificate; without it the call is refused, UNAUTHENTICATED.
  The two keys stay in `ProxyCertificateKey`: 6.x reads them, and they are removed from
  the metadata of everyone else.
- The `Hash` of Envoy's element still gives the fingerprint when the element has no
  `Cert`. Envoy defines it as the SHA-256 digest of the certificate and computes it
  itself, so the doubt that made kariricode/http stop reading a header, a digest of
  another kind, does not exist there. A SHA-1 digest in its place matches no pin.

## Consequences

- A client that reaches the server directly cannot impersonate anyone with
  metadata.
- Deployments behind Envoy use `forward_client_cert_details: SANITIZE_SET`
  (one element) and list the proxy's address.
- The policy is kariricode/http's: the same DN list, fingerprint pins and
  trusted proxies serve HTTP and gRPC.

## Alternatives Considered

- **Trust proxy metadata when it is present.** Rejected: that is the forgery
  the reviewed code allowed.
- **Pick the first or last XFCC element.** Rejected: with
  APPEND_FORWARD the order depends on every hop's settings; refusing is the
  safe reading.
- **Put the DN into metadata for handlers (the reviewed design).**
  Rejected: metadata is the client's namespace; attributes are the server's.

## References

- kariricode/http ClientCertificateMiddleware, TlsConfiguration and its
  decision record 007.
- Envoy, x-forwarded-client-cert; RFC 4514 (DN strings); RFC 5280.
- gRPC authentication guide.
- https://www.envoyproxy.io/docs/envoy/latest/configuration/http/http_conn_man/headers#x-forwarded-client-cert
