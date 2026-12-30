USE alibozar_payment;

CREATE TABLE payment_intents (
  id CHAR(36) PRIMARY KEY,
  order_id CHAR(36) NOT NULL,
  customer_id VARCHAR(64) NOT NULL,
  amount DECIMAL(18,2) NOT NULL,
  currency CHAR(3) NOT NULL,
  status VARCHAR(32) NOT NULL,
  provider VARCHAR(40) NOT NULL,
  provider_reference VARCHAR(128) NULL,
  idempotency_key VARCHAR(128) NOT NULL UNIQUE,
  failure_code VARCHAR(100) NULL,
  created_at DATETIME(6) NOT NULL,
  updated_at DATETIME(6) NOT NULL,
  UNIQUE KEY uq_payment_order_active_ref (provider, provider_reference),
  INDEX idx_payment_order (order_id, created_at),
  INDEX idx_payment_status (status, created_at)
) ENGINE=InnoDB;

CREATE TABLE payment_transactions (
  id CHAR(36) PRIMARY KEY,
  payment_intent_id CHAR(36) NOT NULL,
  transaction_type VARCHAR(24) NOT NULL,
  amount DECIMAL(18,2) NOT NULL,
  currency CHAR(3) NOT NULL,
  status VARCHAR(24) NOT NULL,
  provider_transaction_id VARCHAR(128) NULL,
  provider_response JSON NULL,
  created_at DATETIME(6) NOT NULL,
  CONSTRAINT fk_payment_tx_intent FOREIGN KEY (payment_intent_id) REFERENCES payment_intents(id),
  INDEX idx_payment_tx_intent (payment_intent_id, created_at),
  INDEX idx_payment_provider_tx (provider_transaction_id)
) ENGINE=InnoDB;

CREATE TABLE payment_webhook_inbox (
  provider VARCHAR(40) NOT NULL,
  provider_event_id VARCHAR(128) NOT NULL,
  payload_hash CHAR(64) NOT NULL,
  received_at DATETIME(6) NOT NULL,
  processed_at DATETIME(6) NULL,
  PRIMARY KEY (provider, provider_event_id)
) ENGINE=InnoDB;

CREATE TABLE payment_outbox (
  id CHAR(36) PRIMARY KEY,
  aggregate_id CHAR(36) NOT NULL,
  event_type VARCHAR(120) NOT NULL,
  routing_key VARCHAR(160) NOT NULL,
  payload JSON NOT NULL,
  occurred_at DATETIME(6) NOT NULL,
  published_at DATETIME(6) NULL,
  attempts INT UNSIGNED NOT NULL DEFAULT 0,
  INDEX idx_payment_outbox_pending (published_at, occurred_at)
) ENGINE=InnoDB;
