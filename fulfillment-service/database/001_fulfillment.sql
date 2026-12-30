USE alibozar_fulfillment;

CREATE TABLE fulfillment_orders (
  id CHAR(36) PRIMARY KEY,
  order_id CHAR(36) NOT NULL UNIQUE,
  status VARCHAR(40) NOT NULL,
  shipping_method VARCHAR(40) NOT NULL,
  recipient_name VARCHAR(160) NOT NULL,
  recipient_phone VARCHAR(40) NOT NULL,
  destination JSON NOT NULL,
  tracking_number VARCHAR(80) NULL UNIQUE,
  carrier_code VARCHAR(60) NULL,
  created_at DATETIME(6) NOT NULL,
  updated_at DATETIME(6) NOT NULL,
  INDEX idx_fulfillment_status_created (status, created_at)
) ENGINE=InnoDB;

CREATE TABLE fulfillment_packages (
  id CHAR(36) PRIMARY KEY,
  fulfillment_id CHAR(36) NOT NULL,
  package_number INT UNSIGNED NOT NULL,
  status VARCHAR(32) NOT NULL,
  weight_kg DECIMAL(10,3) NULL,
  length_cm DECIMAL(10,2) NULL,
  width_cm DECIMAL(10,2) NULL,
  height_cm DECIMAL(10,2) NULL,
  created_at DATETIME(6) NOT NULL,
  CONSTRAINT fk_packages_fulfillment FOREIGN KEY (fulfillment_id) REFERENCES fulfillment_orders(id),
  UNIQUE KEY uq_fulfillment_package (fulfillment_id, package_number)
) ENGINE=InnoDB;

CREATE TABLE fulfillment_items (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  fulfillment_id CHAR(36) NOT NULL,
  package_id CHAR(36) NULL,
  order_item_ref VARCHAR(64) NOT NULL,
  variant_id VARCHAR(64) NOT NULL,
  quantity INT UNSIGNED NOT NULL,
  picked_quantity INT UNSIGNED NOT NULL DEFAULT 0,
  packed_quantity INT UNSIGNED NOT NULL DEFAULT 0,
  created_at DATETIME(6) NOT NULL,
  CONSTRAINT fk_items_fulfillment FOREIGN KEY (fulfillment_id) REFERENCES fulfillment_orders(id),
  CONSTRAINT fk_items_package FOREIGN KEY (package_id) REFERENCES fulfillment_packages(id),
  INDEX idx_fulfillment_items_variant (variant_id)
) ENGINE=InnoDB;

CREATE TABLE shipment_events (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  fulfillment_id CHAR(36) NOT NULL,
  event_code VARCHAR(60) NOT NULL,
  event_note VARCHAR(255) NULL,
  location JSON NULL,
  occurred_at DATETIME(6) NOT NULL,
  CONSTRAINT fk_shipment_events_fulfillment FOREIGN KEY (fulfillment_id) REFERENCES fulfillment_orders(id),
  INDEX idx_shipment_events_order (fulfillment_id, occurred_at)
) ENGINE=InnoDB;

CREATE TABLE fulfillment_inbox (
  event_id VARCHAR(128) PRIMARY KEY,
  event_type VARCHAR(160) NOT NULL,
  processed_at DATETIME(6) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE fulfillment_outbox (
  id CHAR(36) PRIMARY KEY,
  aggregate_id CHAR(36) NOT NULL,
  event_type VARCHAR(160) NOT NULL,
  routing_key VARCHAR(180) NOT NULL,
  payload JSON NOT NULL,
  occurred_at DATETIME(6) NOT NULL,
  published_at DATETIME(6) NULL,
  attempts INT UNSIGNED NOT NULL DEFAULT 0,
  INDEX idx_fulfillment_outbox_pending (published_at, occurred_at)
) ENGINE=InnoDB;
