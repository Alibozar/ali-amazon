USE alibozar_saga;

CREATE TABLE sagas (
  id CHAR(36) PRIMARY KEY,
  order_id CHAR(36) NOT NULL UNIQUE,
  status VARCHAR(48) NOT NULL,
  reservation_id VARCHAR(64) NULL,
  payment_intent_id CHAR(36) NULL,
  failure_code VARCHAR(120) NULL,
  version INT UNSIGNED NOT NULL DEFAULT 1,
  started_at DATETIME(6) NOT NULL,
  updated_at DATETIME(6) NOT NULL,
  completed_at DATETIME(6) NULL,
  INDEX idx_saga_status_updated (status, updated_at)
) ENGINE=InnoDB;

CREATE TABLE saga_steps (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  saga_id CHAR(36) NOT NULL,
  step_name VARCHAR(80) NOT NULL,
  step_status VARCHAR(32) NOT NULL,
  correlation_id VARCHAR(128) NULL,
  details JSON NULL,
  created_at DATETIME(6) NOT NULL,
  CONSTRAINT fk_saga_steps_saga FOREIGN KEY (saga_id) REFERENCES sagas(id),
  INDEX idx_saga_steps_saga (saga_id, created_at)
) ENGINE=InnoDB;

CREATE TABLE saga_inbox (
  event_id VARCHAR(128) PRIMARY KEY,
  event_type VARCHAR(160) NOT NULL,
  processed_at DATETIME(6) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE saga_outbox (
  id CHAR(36) PRIMARY KEY,
  saga_id CHAR(36) NOT NULL,
  event_type VARCHAR(160) NOT NULL,
  routing_key VARCHAR(180) NOT NULL,
  payload JSON NOT NULL,
  occurred_at DATETIME(6) NOT NULL,
  published_at DATETIME(6) NULL,
  attempts INT UNSIGNED NOT NULL DEFAULT 0,
  CONSTRAINT fk_saga_outbox_saga FOREIGN KEY (saga_id) REFERENCES sagas(id),
  INDEX idx_saga_outbox_pending (published_at, occurred_at)
) ENGINE=InnoDB;
