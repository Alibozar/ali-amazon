# Phase 58 — Checkout-to-service east-west mTLS

## Scope

This phase enables an opt-in mutual-TLS client profile for the Checkout PHP service and configures its existing direct HTTP dependencies to use mTLS frontends where those frontends and API services exist.

## Implemented

- `checkout-service/src/HttpClient.php` now supports strict PHP stream TLS client authentication when `ALIBOZAR_MTLS_ENABLED=true`.
- The client requires readable CA, client certificate and private key files; verifies the CA chain and peer hostname; rejects self-signed peers; and refuses HTTP URLs while mTLS mode is enabled.
- HTTP redirects are disabled to prevent credentials/client-certificate context from being carried to an unexpected redirect target.
- The opt-in Compose overlay mounts the `checkout-api` client identity and CA read-only.
- Checkout URLs are routed over HTTPS to Cart, Pricing, Customer, Catalog, WMS and Order mTLS frontends.
- The six receiving Nginx frontends accept either the existing `api-gateway` identity or the `checkout-api` workload identity, while still requiring a CA-verified client certificate.
- Added structural and PHP syntax checks to the cumulative QA runner.
- Fixed the Phase 57 structural test to distinguish the Checkout workload certificate mount from Nginx frontend services.

## Validation

- Phase 58 structural test: PASS.
- PHP syntax: PASS.
- Full cumulative QA: 32 PASS, 0 FAIL, 1 SKIP.
- Docker Compose runtime/config validation: SKIP because Docker CLI is unavailable.

## Boundaries and remaining work

- This is a Checkout-originating rollout only. Other PHP services' direct east-west calls are not yet migrated.
- Shipping remains unresolved: `shipping-api` is referenced by Checkout but is absent from the base Compose service definitions, so it was not silently routed to a fabricated frontend.
- Gateway-to-service mTLS remains opt-in and requires PKI issuance plus staging validation.
- RabbitMQ, MySQL, OpenSearch, worker-to-worker and other non-HTTP links are outside this phase.
- The interim Nginx subject-CN allowlist is not a substitute for production SPIFFE/SAN authorization, revocation, automated workload certificate rotation, or production CA operations.
- No deployment was performed.
