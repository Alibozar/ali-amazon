-- Apply once to the existing payment-service database before deploying the Phase 31 publisher.
ALTER TABLE payment_outbox
  ADD COLUMN next_attempt_at DATETIME(6) NULL,
  ADD COLUMN dead_lettered_at DATETIME(6) NULL,
  ADD COLUMN last_error VARCHAR(1000) NULL,
  ADD COLUMN locked_until DATETIME(6) NULL,
  ADD INDEX idx_payment_outbox_due (published_at, dead_lettered_at, next_attempt_at, occurred_at);
