# Phase 28 — Security, Integration & Production Readiness

## Scope completed in this phase
1. API Gateway now exposes public `/health` and `/readyz` checks.
2. API Gateway rejects requests with a declared body larger than 10 MiB before proxying.
3. In-memory rate-limit map now prunes expired entries when it grows beyond 10,000 client keys.
4. Rate limit is configurable with `RATE_LIMIT_PER_MINUTE` (1–10,000; default 120).
5. Added tests for health endpoint and oversized request rejection.
6. Admin-panel Nginx now emits a restrictive same-origin CSP, Permissions-Policy and existing anti-sniff/frame/referrer/no-store headers.
7. Added `scripts/preflight.sh` for Compose configuration and minimum JWT secret checks.
8. Added `scripts/smoke-test.sh` for Gateway health, anonymous access denial and admin-panel HTTP response.
9. Added this production-readiness gap register and event-integration contract guidance.

## Validation performed
- PHP lint: full cumulative project.
- Go tests: API Gateway unit tests.
- JavaScript syntax check: Admin Panel app.js.
- YAML parse: root Compose and Gateway Compose files.
- ZIP integrity check.
- Docker Compose runtime was not available to execute; preflight script was created but not run against a live Docker daemon.

## Security findings — must resolve before production
### Critical / high priority
- **Secret management:** Compose currently uses development database credentials and environment-based JWT secret. Use a managed secret store, rotate all secrets, and never commit `.env`.
- **Network exposure:** root Compose publishes multiple service ports. In production, only the reverse proxy / API Gateway should be publicly reachable; database, RabbitMQ, OpenSearch and microservices must be private.
- **TLS:** terminate HTTPS at a hardened reverse proxy/load balancer; configure secure cookies and HSTS at the TLS edge.
- **Identity hardening:** add email/phone verification, MFA for admins, password reset, brute-force controls, refresh-token revocation and audit trail.
- **Gateway rate limiter:** current limiter is process-local and not shared across replicas. Replace with Redis or edge WAF-based distributed limiting.
- **Admin UI:** token currently resides in sessionStorage. Production should use a hardened BFF/session-cookie design with HttpOnly, Secure, SameSite cookies and CSRF protection.
- **Service authorization:** every service must independently verify ownership and permissions; do not rely only on Gateway role checks.

### Important correctness / resilience gaps
- Event producers and analytics ingestion are not end-to-end connected. Existing outbox publishers/consumers cover only selected domains and are not evidence of full cross-service event coverage.
- Add a common event envelope: `event_id`, `event_type`, `occurred_at`, `producer`, `schema_version`, `correlation_id`, `aggregate_id`, `data`.
- Consumers must implement inbox deduplication, bounded retries, dead-letter queues, replay tooling and poison-message handling.
- Add contract tests for event schemas and consumer compatibility.
- Add tracing (OpenTelemetry), centralized structured logs, metrics, alerting and dashboards.
- Add backup/restore drills, DB migration strategy, disaster recovery RPO/RTO, vulnerability scans and dependency update automation.
- Monetary workflows require decimal-safe arithmetic and reconciliation across Order, Payment, Seller Finance, Refund and Shipping services.

## Event integration status
- Order and Payment outbox infrastructure exists in earlier phases.
- Catalog has an outbox publisher foundation.
- Analytics has an event ingestion endpoint and event deduplication by event_id.
- A complete verified path from each business producer through RabbitMQ to Analytics has not been implemented or tested in this phase.
- Do not treat analytics figures as complete until event producer mapping, delivery, replay and reconciliation tests pass.

## Commands
Preflight:
```bash
./scripts/preflight.sh
```
Smoke test after starting the stack:
```bash
./scripts/smoke-test.sh
```
Override URLs:
```bash
BASE_URL=https://api.example.uz PANEL_URL=https://admin.example.uz ./scripts/smoke-test.sh
```

## Production decision
**Not production-ready yet.** This phase improves baseline controls and adds repeatable checks, but it does not certify security or complete business-event integration. No server deployment or production mutation was performed.
