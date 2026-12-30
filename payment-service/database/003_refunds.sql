USE alibozar_payment;
CREATE TABLE payment_command_inbox (
  event_id VARCHAR(128) PRIMARY KEY,
  event_type VARCHAR(128) NOT NULL,
  processed_at DATETIME(6) NOT NULL
) ENGINE=InnoDB;
CREATE TABLE payment_refunds (
  id CHAR(36) PRIMARY KEY,
  payment_intent_id CHAR(36) NOT NULL,
  order_id CHAR(36) NOT NULL,
  amount DECIMAL(18,2) NOT NULL,
  currency CHAR(3) NOT NULL,
  reason VARCHAR(100) NOT NULL,
  status ENUM('pending_provider','submitted','completed','failed') NOT NULL DEFAULT 'pending_provider',
  provider_reference VARCHAR(128) NULL,
  failure_code VARCHAR(100) NULL,
  requested_event_id VARCHAR(128) NOT NULL,
  created_at DATETIME(6) NOT NULL,
  updated_at DATETIME(6) NOT NULL,
  UNIQUE KEY uq_refund_request_event(requested_event_id),
  UNIQUE KEY uq_refund_intent(payment_intent_id),
  CONSTRAINT fk_refund_intent FOREIGN KEY(payment_intent_id) REFERENCES payment_intents(id),
  INDEX idx_refund_status(status,created_at)
) ENGINE=InnoDB;
