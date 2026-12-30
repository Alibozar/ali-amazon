# Phase 35 — Order Lifecycle & Saga Integration

## Delivered
- Order creation event now carries the authoritative order total, currency, customer ID and full inventory-line attributes needed by downstream WMS.
- Saga forwards order amount/currency into the WMS reservation command; WMS result forwards them into payment-intent creation.
- Saga stores all WMS reservation IDs in `sagas.reservation_ids` while retaining the first ID in the legacy `reservation_id` field.
- Saga commit/release commands now carry the complete `reservation_ids` list.
- Order lifecycle consumer listens to Saga events and updates order status/history:
  - `order.inventory.rejected` → `REJECTED`
  - `order.payment.succeeded` → `PAYMENT_SUCCEEDED`
  - `order.payment.failed` → `PAYMENT_FAILED`
  - `order.payment.compensation_required` → `COMPENSATION_REQUIRED`
  - `order.payment.refunded` → `REFUNDED`
  - `order.ready_for_fulfillment` → `READY_FOR_FULFILLMENT`
  - `order.manual_review_required` → `MANUAL_REVIEW`
- Order consumer uses `order_inbox` deduplication and transactionally writes status/history plus inbox marker.
- Added `order-lifecycle-consumer` Compose service and static lifecycle integration contract test.

## Required migration
Apply `saga-orchestrator/database/migrations/003_multi_reservation_ids.sql` after the existing Saga schema. Back up the database first. A new SQL file is not auto-applied to an existing MySQL volume.

## Known boundaries
- Order creation still accepts client-supplied unit prices; pricing/catalog trust validation is not implemented in this phase.
- `order.payment.succeeded` means the provider/payment service reported success; Order may remain `PAYMENT_SUCCEEDED` while WMS commit is still in progress.
- Multi-line reservation creation is best-effort compensated on a later line failure. It is not a single atomic transaction across all reservation rows.
- Multi-line WMS commit is performed reservation-by-reservation. A partial commit followed by a later failure can require manual inventory reconciliation; no reverse stock-restoration command exists yet.
- Fulfillment creation is not automatically triggered by `order.ready_for_fulfillment`; the Fulfillment event consumer/workflow remains a next integration task.
- Payment provider adapter remains unconfigured; actual money movement is not performed.
- Docker/MySQL/RabbitMQ runtime E2E tests were not run. No deployment or live database migration was performed.

## Verification snapshot
- QA runner: 9 PASS, 0 FAIL, 1 SKIP
- PHP syntax: 86/86 PASS
- Go Gateway tests: PASS
- Admin JavaScript syntax: PASS
- Shell syntax: PASS
- Event envelope fixtures: PASS (invalid fixture rejected as expected)
- Outbox reliability: PASS
- Saga recovery: PASS
- WMS command reliability: PASS
- Order lifecycle/Saga contract: PASS
- Docker runtime: SKIP (Docker CLI unavailable)
- Compose YAML parse: PASS (35 services)
