# ALIBOZAR Cumulative Technical Audit — Phases 01–54

Date: 2026-12-30

## Phase 51 — Signed service-to-service authentication

Implemented signed service-to-service authentication for existing Checkout internal calls to WMS, Catalog, Customer and Order. Each receiving service validates caller identity, timestamp and HMAC-SHA256 using its own receiver-specific secret. Checkout no longer sends the raw shared secret over HTTP headers.

## Phase 52 — Replay and request integrity

Hardened the scoped Checkout-to-WMS/Catalog/Customer/Order HMAC requests. The HMAC includes a random nonce and SHA-256 digest of the exact raw request body. Receivers verify the body digest and atomically claim each nonce in a local filesystem replay cache. Duplicate nonce submissions are rejected. The replay cache is single-host only and does not provide a global replay guarantee across independent replicas.

## Phase 53 — Network segmentation

Added `docker-compose.security.yml` as a hardened network overlay. It separates public edge access, internal application traffic and internal data-plane traffic. The overlay resets host-published ports for application API services, leaving API Gateway and admin panel as intended host entry points. Database, RabbitMQ and OpenSearch are isolated from the edge network. Docker Compose v2.24+ is required for `!reset` semantics.

## Phase 54 — Internal CA and certificate lifecycle tooling

Added `scripts/mtls-pki.sh` for local/staging PKI bootstrap and workload certificate lifecycle operations. It can initialize a development root CA, issue allowlisted workload certificates, verify chain/purpose/hostname, show certificate status, and renew a workload certificate with a new private key. Leaf certificates include DNS SANs, a SPIFFE-style URI SAN and both server/client EKUs. Generated private keys are protected with mode 0600 and the default PKI directory is gitignored.

Phase-specific tests verified valid chain and hostname, SAN/EKU, private-key permissions, rejection of unknown CA, wrong SAN, unknown service identity and overwrite attempts, plus successful key-rotating renewal.

## QA

- Cumulative automated checks: 27 PASS, 0 FAIL, 1 SKIP.
- Skip: Docker Compose config/runtime validation because Docker CLI is unavailable.
- Go Gateway tests, PHP syntax, JavaScript syntax, shell syntax and phase-specific tests passed.

## Residual risks and explicit non-claims

- mTLS is **not active**. Phase 54 does not configure PHP listeners, Go Gateway, clients or sidecars to present/require workload certificates.
- The provided self-signed CA utility is for local/staging bootstrap, not production PKI. It has no HSM, online issuance endpoint, revocation, CRL/OCSP or managed trust-root rotation.
- Certificate renewal is a manual command, not an automated controller. Operators must coordinate reloads and trust-bundle overlap.
- HMAC/replay protection remains scoped to existing Checkout internal calls; all service-to-service paths have not been migrated.
- The Phase 52 replay cache is local-filesystem based and is not a multi-replica guarantee.
- Docker bridge segmentation is coarse and not a substitute for per-service network policy.
- Production readiness is not certified.

## Deployment

No deployment, live database change or production configuration mutation was performed.
