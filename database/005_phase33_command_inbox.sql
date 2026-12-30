-- Apply once to the existing alibozar_wms database before starting the Phase 33 worker.
CREATE TABLE wms_command_inbox (
  event_id VARCHAR(128) PRIMARY KEY,
  event_type VARCHAR(128) NOT NULL,
  processed_at DATETIME(6) NOT NULL,
  INDEX idx_wms_command_processed(processed_at)
) ENGINE=InnoDB;
