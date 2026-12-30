# PHASE 52 — Request Integrity, Replay Defense and Transport Security Readiness

Date: 2026-12-30

## Scope

This phase hardens the existing Checkout-to-WMS/Catalog/Customer/Order HMAC channel. It adds body binding and a single-use nonce guard. It does **not** claim that mTLS or automated secret rotation has been deployed.

## Implemented

1. Every signed internal request now carries a cryptographically random 192-bit nonce.
2. The HMAC canonical input is `UPPERCASE_METHOD + newline + URL_PATH + newline + UNIX_TIMESTAMP + newline + CALLER + newline + NONCE + newline + SHA256_BODY`.
3. The receiver independently hashes the exact raw HTTP body and compares it with the signed body digest before accepting the signature.
4. A successful nonce is atomically claimed under a filesystem lock. Reuse is rejected, including concurrent attempts against the same local filesystem.
5. Replay entries older than 120 seconds are pruned. Timestamp acceptance remains ±60 seconds.
6. Replay-cache storage defaults to `${sys_temp_dir}/alibozar-internal-auth-replay`; operators may set `INTERNAL_AUTH_REPLAY_DIR` to a protected writable directory.
7. Checkout signs GET and POST requests; Order verifies the exact raw POST body before JSON parsing.
8. Regression tests cover replay rejection, body tampering, caller mismatch, stale timestamps, weak secrets, signature mismatch and sender/receiver interoperability.

## Critical deployment constraints

- The replay cache is **single-host/single-filesystem**. Multiple replicas with separate local filesystems can accept the same nonce independently. Before horizontal scaling, replace `claimNonce` with a shared atomic Redis `SET key value NX EX` or equivalent transactional database operation. Do not simply mount an unreliable shared network filesystem.
- HMAC does not encrypt traffic. Use TLS for all service-to-service traffic even on private networks.
- mTLS is not configured in this repository. A production rollout needs an internal CA, per-service certificates, SAN-based identity validation, automated issuance/renewal, trust-bundle rotation, and an ingress policy that rejects plaintext internal traffic.
- Secret rotation is not automated. Use a two-key overlap window: deploy receivers accepting current and next key IDs, rotate senders, verify traffic, then revoke the old key. Never place real secrets in Git or the ZIP archive.
- The current caller allowlist remains `checkout-service` for the protected paths. New callers require explicit route-level authorization and dedicated credentials.
- The cache directory must be writable only by the service user and must not be exposed as a public volume.

## Recommended production rollout order

1. Deploy TLS/mTLS at the service mesh or reverse-proxy layer and verify certificate identity.
2. Introduce a shared replay backend and test atomic nonce claims under concurrent replicas.
3. Add key IDs and dual-key rotation support; exercise rotation in staging.
4. Apply deny-by-default network policies and remove public host port exposure for internal-only services.
5. Run load, failure, certificate-expiry, rotation and cross-replica replay tests before production approval.

## Verification

- `bash scripts/test-phase51-service-auth.sh`
- `bash scripts/test-phase52-replay-integrity.sh`
- `bash scripts/qa-run.sh`

Docker runtime validation remains dependent on Docker CLI availability. No production deployment was performed.
