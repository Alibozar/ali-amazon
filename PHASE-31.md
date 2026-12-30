# PHASE 31 — Reliable Messaging & Outbox Retry Management

Added retry scheduling, row leases, terminal dead-letter state and error tracking to Order, Payment, Saga, Fulfillment and Catalog outbox publishers. Added one-time SQL migrations and static QA coverage. See `docs/PHASE31_RELIABLE_MESSAGING.md`.

Apply the per-service migrations before running updated publishers. No live infrastructure was modified and no deployment was performed.
