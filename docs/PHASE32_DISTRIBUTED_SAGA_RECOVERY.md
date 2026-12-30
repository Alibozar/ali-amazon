# PHASE 32 — Distributed Transaction & Saga Recovery

## Implemented
- Saga orchestrator now handles `wms.reservation.commit_failed`.
- If inventory commit fails after payment success, Saga enters `COMPENSATING_PAYMENT` and emits `payment.refund_requested` plus `order.payment.compensation_required`.
- `payment.refunded` completes compensation and marks the Saga `FAILED` (the order is failed but refund compensation succeeded).
- `payment.refund.failed` moves Saga to `MANUAL_REVIEW` and emits `order.manual_review_required`.
- `recoverExpired()` scans stale in-flight Saga records with `FOR UPDATE SKIP LOCKED` and processes at most 500 per pass.
- Timeout policy is 10 minutes based on `sagas.updated_at`:
  - `WAITING_INVENTORY` → `FAILED`, emit `order.inventory.rejected`.
  - `WAITING_PAYMENT` → `COMPENSATING`, request WMS reservation release and fail the order.
  - `COMMITTING_INVENTORY` → `COMPENSATING_PAYMENT`, request payment refund and manual order compensation notice.
  - `COMPENSATING` or `COMPENSATING_PAYMENT` → `MANUAL_REVIEW` with an operator event.
- Added `saga-recovery-worker` to root Compose. It polls every 30 seconds by default, batch 100.
- Recovery is transactionally recorded in Saga state, steps and outbox. Multiple workers use row locks with `SKIP LOCKED`.

## Critical integration boundary
This phase creates Saga-side commands/events and timeout decisions. It does **not** implement the WMS consumer for `wms.reservation.commit_requested` / `release_requested`, nor a Payment consumer/adapter for `payment.refund_requested`. Existing WMS event consumer remains validate/log only. Therefore compensation is not end-to-end operational until those adapters are implemented and tested. `wms.reservation.commit_failed`, `payment.refunded` and `payment.refund.failed` need trusted producers.

## Timeout and operational policy
The 10-minute timeout is a development default, not a business SLA. Before production, tune it per payment provider, inventory SLA and order type. The recovery worker must only be enabled after the database schema and event producers are verified. The worker does not automatically refund money or mutate WMS stock itself.

## Validation
- Go Gateway unit tests.
- PHP syntax validation for all services.
- JavaScript and shell syntax validation.
- Event envelope fixtures.
- Outbox reliability contract checks.
- Saga timeout/recovery static contract checks.
- Docker Compose runtime was not run in this environment (Docker CLI unavailable).

## Remaining risks
- No live MySQL transaction/race tests.
- No integration tests with RabbitMQ or payment provider.
- No refund idempotency contract with Payment Service.
- No admin UI for `MANUAL_REVIEW`.
- Timeout events and retries require monitoring, alerting and operator playbooks.
- Saga event transitions still need explicit state-transition matrix tests and version-based optimistic concurrency at API boundaries.
