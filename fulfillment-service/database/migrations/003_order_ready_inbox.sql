USE alibozar_fulfillment;
CREATE TABLE fulfillment_order_requests (
  order_id CHAR(36) PRIMARY KEY,
  source_event_id VARCHAR(128) NOT NULL UNIQUE,
  status ENUM('AWAITING_DELIVERY_DETAILS','FULFILLMENT_CREATED') NOT NULL DEFAULT 'AWAITING_DELIVERY_DETAILS',
  received_at DATETIME(6) NOT NULL,
  updated_at DATETIME(6) NOT NULL,
  INDEX idx_fulfillment_requests_status(status,received_at)
) ENGINE=InnoDB;
