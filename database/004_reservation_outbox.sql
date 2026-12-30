-- Phase 4: transactional outbox. Broker publisher reads pending rows and marks published_at.
CREATE TABLE event_outbox (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  event_type VARCHAR(128) NOT NULL,
  payload JSON NOT NULL,
  created_at DATETIME NOT NULL,
  published_at DATETIME NULL,
  attempts INT UNSIGNED NOT NULL DEFAULT 0,
  last_error VARCHAR(1000) NULL,
  INDEX idx_outbox_pending(published_at,created_at,id)
) ENGINE=InnoDB;
