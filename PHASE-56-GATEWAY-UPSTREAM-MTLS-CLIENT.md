# Phase 56 — Gateway-to-Upstream mTLS Client Transport

## Scope and implementation

- Added `LoadMTLSClientConfig`, requiring a client certificate, private key and trusted CA bundle.
- TLS minimum version is TLS 1.3. The transport presents the Gateway workload certificate and validates the upstream certificate chain.
- Upstream DNS identity is verified by Go's TLS transport using the service hostname from the route URL; no `InsecureSkipVerify` override is used.
- `UPSTREAM_MTLS_ENABLED=true` switches allowlisted upstream route schemes from HTTP to HTTPS.
- Missing or invalid client credentials cause Gateway startup failure when the feature is enabled.
- Compose overlay and `.env.example` expose explicit opt-in configuration.

## Critical rollout limitation

This is the Gateway's outbound mTLS client foundation. It does **not** mean every service is currently mTLS-enabled. Existing PHP services use PHP's built-in HTTP server and currently listen in plaintext. They need TLS-capable frontends/listeners, per-service server certificates with matching DNS SANs, and mandatory client-certificate verification before this option can be enabled. Keep `UPSTREAM_MTLS_ENABLED=false` in the current stack to avoid breaking routing.

## Validation

` scripts/test-phase56-upstream-mtls.sh ` covers Go tests, TLS 1.3 client configuration, trusted CA, successful mutual handshake and opt-in HTTPS routing configuration. Docker runtime is not claimed unless executed in an environment with Docker.

## Security notes

- Do not set `InsecureSkipVerify`.
- Issue distinct service certificates; ensure each certificate SAN matches its Compose DNS service name.
- Keep private keys read-only and out of Git.
- Use a production CA/secret manager and automated rotation before production deployment.
