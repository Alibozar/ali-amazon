# Phase 33 — WMS command handling and payment refund workflow

## Implemented

- WMS RabbitMQ consumer now handles `wms.reservation.create_requested`, `wms.reservation.commit_requested`, and `wms.reservation.release_requested`.
- WMS command inbox deduplicates `event_id`. Reservation creation also uses the event ID as its reservation idempotency key; commit and release use the reservation's state machine for replay safety.
- WMS publishes `wms.reservation.created`, `wms.reservation.rejected`, `wms.reservation.committed`, `wms.reservation.commit_failed`, and `wms.reservation.released` results.
- Payment refund consumer stores `payment.refund_requested` in a durable inbox and creates a pending refund record. It does not claim that money was returned.
- `FinalizeRefund.php` is an operator/provider-confirmed CLI. Only after a trusted provider outcome is supplied does it mark the refund completed/failed and add `payment.refunded` or `payment.refund.failed` to the payment outbox.
- Compose now includes the payment refund consumer and configures the WMS consumer with its database connection.

## Important boundaries

- Phase 33 supports **one inventory line per Saga create command**. Multi-line orders are rejected with `phase33_requires_exactly_one_inventory_line`; the Saga contract currently stores one `reservation_id`. A proper multi-line reservation aggregate is a follow-on change.
- Each WMS domain operation commits through the existing `ReservationService` transaction. Inbox insertion occurs immediately after that transaction, not in the same transaction. A crash between these steps can redeliver the command; reservation idempotency/state checks protect the inventory operation, but this is not a single atomic inbox+domain transaction.
- WMS result events are published directly with publisher confirms. If the process crashes after publish and before ack, duplicates are possible; Saga inbox deduplication is required.
- Payment refund requests remain `pending_provider` until a real provider adapter/operator confirms the outcome. No external payment gateway is configured and no actual refund is executed by this scaffold.
- `FinalizeRefund.php` must only be run after a verified provider result. It is a privileged operational command; do not expose it as a public API.
- WMS and Payment migrations must be applied once to existing databases before starting the new workers:
  - `database/005_phase33_command_inbox.sql` in `alibozar_wms`.
  - `payment-service/database/003_refunds.sql` in `alibozar_payment`.
  - Phase 31 payment outbox reliability migration must also be applied if not already applied.
- Existing MySQL named volumes do not automatically rerun init scripts. Back up and apply migrations deliberately.
- Local Compose credentials are development placeholders. Rotate all secrets before any shared or production environment.

## Operator refund finalization

```bash
# Only after the provider confirms a successful refund:
php src/FinalizeRefund.php <refund_uuid> completed <provider_reference>

# If the provider definitively reports failure:
php src/FinalizeRefund.php <refund_uuid> failed <failure_code>
```

The command emits an outbox event; the payment outbox publisher sends it to Saga. A pending refund must not be finalized based on an assumption or timeout alone.

## Verification status

Static syntax/contract checks are run by `scripts/phase33-qa.sh`. Docker/MySQL/RabbitMQ runtime and real payment-provider integration are not claimed unless separately executed against live test infrastructure.
