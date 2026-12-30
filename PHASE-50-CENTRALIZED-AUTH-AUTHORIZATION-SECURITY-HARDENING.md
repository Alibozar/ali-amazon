# PHASE 50 — Centralized Authentication, Authorization & Security Hardening

Date: 2026-12-30

## Scope and evidence

This phase audits and hardens the existing Go API Gateway and PHP Identity Service. It does not claim that all microservices independently enforce authentication; that remains a service-by-service verification requirement.

## Changes implemented

1. **Identity route registration:** registered `/api/v1/auth` to `identity-api:8095`. Before this change, the Gateway's public-auth and path-rewrite branches existed, but the route was absent from the route allowlist, so the documented Identity endpoints could not be reached through the Gateway.
2. **Trusted-header boundary:** the reverse-proxy director now removes client-supplied identity headers (`X-Authenticated-*`, `X-Buyer-ID`) and forwarding metadata (`Forwarded`, `X-Forwarded-*`, `X-Real-IP`) before adding Gateway-derived identity and forwarding values.
3. **Protected identity propagation:** Gateway-derived `X-Authenticated-User` and `X-Authenticated-Role` are forwarded only for requests that passed JWT authentication. Public register/login/refresh requests do not receive synthetic identity headers.
4. **Authorization token preservation:** the bearer token remains forwarded to upstream services for independent verification.
5. **Regression tests:** added route registration checks for register/login/refresh/me and tests proving spoofed identity/forwarding headers are stripped while Authorization is retained.

## Existing controls retained

- HS256 JWT signature, issuer, audience, expiry and not-before validation.
- Explicit route allowlist and permission-based read/write checks.
- Warehouse-specific permission check.
- Request body size cap, baseline security headers and process-local rate limiting.
- Identity Service password hashing with Argon2id and one-time refresh-token rotation (as documented by the existing implementation).

## Security limitations / not certified

- JWT access tokens are not immediately revoked on logout; they remain valid until expiry.
- HS256 uses a shared secret. Asymmetric signing, key rotation and JWKS are not implemented here.
- Rate limiting is in-memory per Gateway process, not distributed; login/register-specific brute-force controls are not implemented.
- No MFA, email verification, password reset or complete session/device management.
- The Gateway forwards the bearer token and trusted identity headers, but this phase does not prove every upstream microservice independently validates the token or enforces object-level ownership. Internal service network isolation and service-to-service credentials require further work.
- `TRUST_PROXY=true` must only be enabled behind a trusted proxy that overwrites client-supplied forwarding headers. Leave it false otherwise.
- No Docker runtime, database integration, penetration test, load test or production deployment was performed in this environment.

## Verification

Run `go test ./...` in `api-gateway` and the cumulative `scripts/qa-run.sh`. Results are recorded in `AUDIT-QA-RESULTS.txt` and the cumulative audit report.
