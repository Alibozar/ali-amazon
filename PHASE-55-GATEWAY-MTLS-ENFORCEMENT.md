# Phase 55 — API Gateway mTLS Listener and Client Certificate Enforcement

## Scope

This phase wires the Phase 54 local/staging PKI artifacts into the Go API Gateway. It adds an opt-in TLS 1.3 listener that requires and verifies a client certificate against the configured private CA. Existing HTTP compatibility remains available unless explicitly disabled.

## Implementation

- `MTLS_LISTEN_ADDR` enables the mTLS listener (for example `:8443`).
- `MTLS_CERT_FILE`, `MTLS_KEY_FILE`, and `MTLS_CLIENT_CA_FILE` are mandatory when the listener is enabled.
- `LoadMTLSServerConfig` loads the gateway key pair and client CA pool.
- TLS minimum version is TLS 1.3.
- `ClientAuth` is `RequireAndVerifyClientCert`; no client certificate or an untrusted chain is rejected by Go's TLS stack.
- `DISABLE_HTTP_LISTENER=true` disables the plaintext HTTP listener. Do this only after the trusted ingress/client path is configured to use mTLS.
- The Compose overlay mounts the local PKI directory read-only. Do not commit generated keys or use the development CA in production.

## Validation

Run `scripts/test-phase55-mtls-gateway.sh` and the full `scripts/qa-run.sh` suite. Tests cover missing mTLS inputs, CA loading, TLS 1.3 minimum, mandatory client certificate verification, and valid workload certificate fixtures.

## Limitations / rollout requirements

- This phase secures the API Gateway's inbound mTLS listener. It does not yet convert every Gateway-to-microservice upstream connection to mTLS; PHP services still need compatible TLS listeners and per-service client identity verification.
- The local CA is for development/staging only. Production requires protected CA custody, short-lived certificates, revocation/rotation operations, and secret-manager integration.
- Compose runtime was not verified unless Docker CLI is available.
- Do not set `DISABLE_HTTP_LISTENER=true` until an mTLS-capable ingress and all intended callers have been provisioned and tested.
