-- Phase 34: durable WMS command deduplication and transactional result outbox.
CREATE TABLE IF NOT EXISTS wms_command_inbox (
  event_id VARCHAR(128) PRIMARY KEY,
  event_type VARCHAR(128) NOT NULL,
  processed_at DATETIME(6) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS wms_command_results (
  command_event_id VARCHAR(128) PRIMARY KEY,
  result_event_id BIGINT UNSIGNED NOT NULL,
  result_event_type VARCHAR(128) NOT NULL,
  created_at DATETIME(6) NOT NULL,
  UNIQUE KEY uq_wms_command_result_outbox(result_event_id),
  CONSTRAINT fk_wms_command_result_outbox FOREIGN KEY(result_event_id) REFERENCES event_outbox(id)
) ENGINE=InnoDB;
