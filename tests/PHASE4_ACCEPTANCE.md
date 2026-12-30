# Phase 4 acceptance / integration checklist

Run only in disposable MySQL 8.0.16+ with migrations 001–004 applied.

1. Reserve quantity 5 against FIFO batches 3 and 7; reservation allocations are 3+2; batch on-hand remains unchanged; inventory reserved increases by 5.
2. FEFO allocates earliest non-expired expiry first; null expiry is last.
3. Release active reservation: reserved balance decreases; allocations are deleted; batch on-hand remains unchanged.
4. Expire active reservation: same as release, status becomes expired.
5. Commit: allocated batch on-hand decreases; inventory total and reserved both decrease; ledger rows are negative; status becomes committed.
6. Commit repeated: idempotent success; no second stock decrement.
7. Release repeated: no second reserved decrement.
8. Reuse idempotency key with different payload: HTTP 409.
9. Request above balance or batch availability: rollback leaves balances and reservations unchanged.
10. Concurrent reserve requests: no negative available stock; verify with two independent DB connections.
11. Concurrent commit/release/expiry: exactly one terminal transition wins.
12. Outbox row is inserted in same transaction as each successful state transition.
13. Verify `SUM(stock_batches.quantity_on_hand)` equals `inventory_balances.quantity_total` after each commit/receipt.
14. Ensure worker retries transient lock failures on next pass.

Known limitations:
- This package does not yet implement receipt/transfer posting to keep batches and balances synchronized.
- Outbox publisher to RabbitMQ and event consumer are not included.
- No real MySQL integration test was run in this build environment.
- API authentication and authorization must be added before exposure beyond a trusted internal network.
