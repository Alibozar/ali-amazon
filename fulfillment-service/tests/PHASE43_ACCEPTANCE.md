# Phase 43 Acceptance

- [x] Split shipment request supports 1–50 warehouse groups.
- [x] Every fulfillment item quantity must be allocated exactly once in aggregate.
- [x] Unknown item refs, invalid quantities, over-allocation and under-allocation are rejected.
- [x] Canonical split-plan SHA-256 protects retries from changing an accepted plan.
- [x] Shipment and shipment-item rows are persisted in one Fulfillment DB transaction.
- [x] One transactional outbox event is created per warehouse shipment.
- [x] Shipping inbox deduplicates shipment events.
- [x] Shipping creates a delivery job only when required address, identity, weight and active rate data are present.
- [x] Missing data remains in explicit pending integration status.
- [x] Static QA contract passed; Docker runtime and live DB/broker tests were not run.
