-- Apply once to the existing fulfillment-service database before deploying the Phase 31 publisher.
ALTER TABLE fulfillment_outbox
  ADD COLUMN next_attempt_at DATETIME(6) NULL,
  ADD COLUMN dead_lettered_at DATETIME(6) NULL,
  ADD COLUMN last_error VARCHAR(1000) NULL,
  ADD COLUMN locked_until DATETIME(6) NULL,
  ADD INDEX idx_fulfillment_outbox_due (published_at, dead_lettered_at, next_attempt_at, occurred_at);
