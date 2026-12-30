# PHASE 51 — Signed Service-to-Service Authentication

Date: 2026-12-30

## Objective
Strengthen the existing Checkout-to-internal-service HTTP trust boundary. This phase is a scoped signed-request improvement, not a claim that the entire platform has achieved complete Zero-Trust architecture.

## Implemented

1. Added a reusable PHP `InternalServiceAuth` verifier to WMS, Catalog, Customer and Order services.
2. Protected the existing Checkout-only internal endpoints with a timestamped HMAC-SHA256 request signature.
3. The canonical signature input is `UPPERCASE_METHOD + newline + URL_PATH + newline + UNIX_TIMESTAMP + newline + CALLER_SERVICE_NAME`.
4. The receiver requires caller identity `checkout-service`, a configured receiver-specific secret of at least 32 characters, a valid HMAC, and a timestamp within 60 seconds.
5. Checkout's HTTP client signs requests to these internal endpoints using each receiver's existing distinct secret.
6. The raw shared secret is removed from outbound headers; only caller name, timestamp and signature are transmitted.
7. Added tests for valid signature, tampering, wrong caller, stale timestamp, weak secret, method mismatch and sender/receiver interoperability.
8. Updated the prior Customer internal-auth QA assertion to check the new signed-request verifier.

## Protected call paths

- Checkout → Catalog: `/internal/v1/variants/{id}`
- Checkout → WMS: `/internal/v1/inventory/{variant}/{warehouse}` and `/warehouses`
- Checkout → Customer: `/internal/customers/{buyer}/addresses/{address}`
- Checkout → Order: `/v1/internal/orders/from-checkout`

## Security boundaries and limitations

- This is HMAC-based shared-secret authentication, not mutual TLS. Deploy only over a private trusted network with TLS where possible.
- A signed request can be replayed within the 60-second validity window. A distributed nonce/replay cache and body-digest signing remain future work.
- Each receiving service currently authorizes the named caller `checkout-service`; adding other service callers requires explicit allowlist and dedicated credentials.
- The phase does not retrofit every HTTP endpoint or event consumer in every microservice. Unlisted service-to-service paths remain subject to separate audit.
- Secrets remain environment-managed; production-grade secret manager integration and automated rotation are not implemented.
- Docker runtime and network-policy tests were not possible because Docker CLI is unavailable in this environment.

## Verification

`bash scripts/test-phase51-service-auth.sh` verifies the signature and sender/receiver contract. The cumulative `bash scripts/qa-run.sh` result is recorded in `AUDIT-QA-RESULTS.txt`.
