# Phase 34 — WMS Command Reliability

## Delivered
- WMS command consumer now accepts 1–100 inventory lines for reservation creation.
- Commit/release commands accept `reservation_ids` (legacy singular `reservation_id` remains accepted).
- Command result events are written to WMS `event_outbox`; the consumer no longer publishes result events directly to RabbitMQ.
- `wms_command_results` maps each command `event_id` to one durable outbox row. Redelivery checks this mapping before doing work.
- Inbox, command-result mapping and result outbox row are committed in one WMS database transaction.
- Failure/rejection results are also persisted through the outbox.
- QA runner includes a static WMS reliability contract test.

## Required migration
Apply `database/migrations/005_command_inbox_results.sql` only after the WMS base schema and `database/004_reservation_outbox.sql` exist. Existing MySQL volumes do not automatically execute a new migration file. Back up the database and apply it through the normal migration process.

## Important boundaries
- `ReservationService` still owns its own transactions. Inventory mutations and the command-result/outbox transaction are not one single DB transaction. The stable per-line reservation idempotency key makes a repeated create command recoverable in the common retry case, but this is not a strict atomic multi-line reservation transaction.
- A failure after some lines reserve triggers best-effort release compensation. This is not a distributed transaction; operational review and additional recovery tests are required before production.
- The WMS outbox publisher remains at-least-once. Consumers must deduplicate by event ID.
- Payment refund requests still require a trusted payment-provider result; no external money movement is performed by this phase.
- Docker/MySQL/RabbitMQ runtime tests were not executed in this environment.
- No deployment or live database migration was performed.

## Verification snapshot
- Go API Gateway tests: PASS
- PHP syntax: PASS (all project PHP files)
- Admin JavaScript syntax: PASS
- Shell syntax: PASS
- Event envelope fixtures: PASS
- Outbox reliability contract: PASS
- Saga recovery contract: PASS
- WMS command reliability contract: PASS
- Docker Compose YAML parse: PASS (34 services)
- Docker runtime integration: SKIP (Docker CLI unavailable)
