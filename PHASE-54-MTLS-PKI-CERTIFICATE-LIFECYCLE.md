# PHASE 54 — Internal CA, Workload Certificates and Certificate Lifecycle

Date: 2026-12-30

## Delivered

- Added `scripts/mtls-pki.sh` for a local/staging PKI bootstrap using OpenSSL.
- `init-ca` creates a self-signed development root CA with CA constraints and a protected private key.
- `issue <service>` issues a distinct workload certificate and key for an allowlisted ALIBOZAR workload.
- Leaf certificates contain DNS SANs (`<service>` and `<service>.alibozar.internal`), a SPIFFE-style URI identity, and both server/client EKUs to support mutual TLS roles.
- `verify <service>` checks chain trust, server purpose, hostname/SAN and current validity.
- `renew <service>` creates a new leaf key and certificate, validates them, and replaces the workload pair; the CA remains unchanged.
- `status` reports certificate subjects, expiry dates and SANs.
- Generated PKI material defaults to `.local-mtls-pki/`, is gitignored, and private keys are created with mode 0600.
- Unknown service identities and overwrite attempts are rejected.

## Example (local/staging only)

```bash
export MTLS_PKI_DIR=/secure/local/path/alibozar-pki
bash scripts/mtls-pki.sh init-ca
bash scripts/mtls-pki.sh issue checkout-api
bash scripts/mtls-pki.sh verify checkout-api
bash scripts/mtls-pki.sh status
# Planned/manual rotation: schedule in a controlled maintenance window
bash scripts/mtls-pki.sh renew checkout-api
```

Each workload must receive its own certificate and key through a secret manager or orchestrator secret mount. Distribute only the CA certificate as the trust bundle. Do not copy the CA private key into application containers.

## Security boundaries and limitations

- This is a local/staging bootstrap and lifecycle utility, not a production CA service. The root CA is self-signed and has no online issuance endpoint, HSM integration, revocation service, CRL/OCSP, or automated scheduler.
- `renew` is a manual operation. Operators must coordinate trust-bundle overlap, reload/restart behavior and expiry monitoring. A future automated controller is required for unattended renewal.
- This phase does not configure the PHP listeners, Go Gateway, Docker proxy/sidecars or service clients to present/require these certificates. Therefore mTLS is **not active** and internal traffic is not newly encrypted by this phase.
- A production rollout must use a managed internal CA (or hardened step-ca/Vault PKI), separate workload identities, short-lived certs, revocation, protected key delivery, trust-root rotation, and listener/client enforcement. Verify both client and server SAN identities in every connection.
- HMAC authentication from Phases 51–52 remains application-layer integrity/authentication and does not replace transport mTLS.

## Verification

Run:

```bash
bash scripts/test-phase54-mtls-pki.sh
bash scripts/qa-run.sh
```

Tests cover CA and leaf issuance, chain and hostname verification, SAN/EKU, private-key permissions, unknown CA, wrong SAN, unknown identity, overwrite protection and key-rotating renewal. Docker runtime validation remains separate and requires Docker Compose in staging.
