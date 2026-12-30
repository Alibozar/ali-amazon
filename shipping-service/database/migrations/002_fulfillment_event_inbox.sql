USE alibozar_shipping;
CREATE TABLE shipping_inbox (
  event_id VARCHAR(128) PRIMARY KEY,
  event_type VARCHAR(160) NOT NULL,
  processed_at DATETIME(6) NOT NULL
) ENGINE=InnoDB;
CREATE TABLE shipping_fulfillment_events (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  event_id VARCHAR(128) NOT NULL UNIQUE,
  fulfillment_id CHAR(36) NOT NULL,
  order_id CHAR(36) NOT NULL,
  integration_status ENUM('AWAITING_DELIVERY_DETAILS','DELIVERY_CREATED') NOT NULL,
  details JSON NULL,
  received_at DATETIME(6) NOT NULL,
  INDEX idx_shipping_fulfillment_order(order_id)
) ENGINE=InnoDB;
