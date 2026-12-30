CREATE DATABASE IF NOT EXISTS alibozar_checkout CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
USE alibozar_checkout;

CREATE TABLE checkout_sessions (
  id CHAR(36) PRIMARY KEY,
  cart_id CHAR(36) NOT NULL,
  buyer_id VARCHAR(128) NOT NULL,
  idempotency_key VARCHAR(128) NOT NULL,
  request_hash CHAR(64) NOT NULL,
  status ENUM('STARTED','VALIDATING','AWAITING_ORDER','ORDER_CREATED','FAILED') NOT NULL DEFAULT 'STARTED',
  currency CHAR(3) NOT NULL DEFAULT 'UZS',
  subtotal DECIMAL(18,2) NOT NULL DEFAULT 0,
  shipping_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  total_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  order_id CHAR(36) NULL,
  failure_code VARCHAR(100) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_checkout_idempotency (buyer_id,idempotency_key),
  INDEX idx_checkout_cart (cart_id,created_at),
  INDEX idx_checkout_status (status,updated_at)
) ENGINE=InnoDB;

CREATE TABLE checkout_lines (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  checkout_id CHAR(36) NOT NULL,
  product_id CHAR(36) NOT NULL,
  variant_id CHAR(36) NULL,
  seller_id CHAR(36) NOT NULL,
  quantity INT UNSIGNED NOT NULL,
  unit_amount DECIMAL(18,2) NOT NULL,
  line_total DECIMAL(18,2) NOT NULL,
  price_version INT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_checkout_lines_session FOREIGN KEY (checkout_id) REFERENCES checkout_sessions(id) ON DELETE CASCADE,
  INDEX idx_checkout_lines_session (checkout_id)
) ENGINE=InnoDB;

CREATE TABLE checkout_outbox (
  event_id CHAR(36) PRIMARY KEY,
  event_type VARCHAR(120) NOT NULL,
  aggregate_id CHAR(36) NOT NULL,
  payload JSON NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  published_at TIMESTAMP NULL,
  INDEX idx_checkout_outbox_pending (published_at,created_at)
) ENGINE=InnoDB;
