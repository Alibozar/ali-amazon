USE alibozar_order;

CREATE TABLE orders (
  id CHAR(36) PRIMARY KEY,
  order_number VARCHAR(32) NOT NULL UNIQUE,
  customer_id VARCHAR(64) NOT NULL,
  status VARCHAR(40) NOT NULL,
  currency CHAR(3) NOT NULL,
  subtotal DECIMAL(18,2) NOT NULL,
  total DECIMAL(18,2) NOT NULL,
  idempotency_key VARCHAR(128) NOT NULL UNIQUE,
  version INT UNSIGNED NOT NULL DEFAULT 1,
  created_at DATETIME(6) NOT NULL,
  updated_at DATETIME(6) NOT NULL,
  INDEX idx_orders_customer_created (customer_id, created_at),
  INDEX idx_orders_status_created (status, created_at)
) ENGINE=InnoDB;

CREATE TABLE order_items (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id CHAR(36) NOT NULL,
  product_id VARCHAR(64) NOT NULL,
  variant_id VARCHAR(64) NOT NULL,
  seller_id VARCHAR(64) NOT NULL,
  warehouse_id VARCHAR(64) NOT NULL,
  product_name_snapshot VARCHAR(255) NOT NULL,
  sku_snapshot VARCHAR(100) NULL,
  quantity INT UNSIGNED NOT NULL,
  unit_price DECIMAL(18,2) NOT NULL,
  line_total DECIMAL(18,2) NOT NULL,
  created_at DATETIME(6) NOT NULL,
  CONSTRAINT fk_order_items_order FOREIGN KEY (order_id) REFERENCES orders(id),
  INDEX idx_order_items_variant (variant_id)
) ENGINE=InnoDB;

CREATE TABLE order_outbox (
  id CHAR(36) PRIMARY KEY,
  aggregate_id CHAR(36) NOT NULL,
  event_type VARCHAR(120) NOT NULL,
  routing_key VARCHAR(160) NOT NULL,
  payload JSON NOT NULL,
  occurred_at DATETIME(6) NOT NULL,
  published_at DATETIME(6) NULL,
  attempts INT UNSIGNED NOT NULL DEFAULT 0,
  INDEX idx_order_outbox_pending (published_at, occurred_at)
) ENGINE=InnoDB;

CREATE TABLE order_inbox (
  event_id VARCHAR(128) PRIMARY KEY,
  event_type VARCHAR(120) NOT NULL,
  processed_at DATETIME(6) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE order_status_history (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id CHAR(36) NOT NULL,
  from_status VARCHAR(40) NULL,
  to_status VARCHAR(40) NOT NULL,
  reason VARCHAR(255) NULL,
  created_at DATETIME(6) NOT NULL,
  CONSTRAINT fk_order_history_order FOREIGN KEY (order_id) REFERENCES orders(id),
  INDEX idx_order_history_order (order_id, created_at)
) ENGINE=InnoDB;
