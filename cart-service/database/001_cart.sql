CREATE DATABASE IF NOT EXISTS alibozar_cart CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
USE alibozar_cart;

CREATE TABLE carts (
  id CHAR(36) PRIMARY KEY,
  owner_type ENUM('USER','GUEST') NOT NULL,
  owner_id VARCHAR(128) NOT NULL,
  currency CHAR(3) NOT NULL DEFAULT 'UZS',
  status ENUM('ACTIVE','CHECKED_OUT','ABANDONED') NOT NULL DEFAULT 'ACTIVE',
  version INT UNSIGNED NOT NULL DEFAULT 1,
  expires_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_cart_owner_active (owner_type,owner_id,status),
  INDEX idx_cart_expiry (status,expires_at)
) ENGINE=InnoDB;

CREATE TABLE cart_items (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  cart_id CHAR(36) NOT NULL,
  product_id CHAR(36) NOT NULL,
  variant_id CHAR(36) NULL,
  seller_id CHAR(36) NOT NULL,
  quantity INT UNSIGNED NOT NULL,
  added_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_cart_line (cart_id,product_id,variant_id,seller_id),
  INDEX idx_cart_items_cart (cart_id),
  CONSTRAINT fk_cart_items_cart FOREIGN KEY (cart_id) REFERENCES carts(id) ON DELETE CASCADE,
  CONSTRAINT chk_cart_qty CHECK (quantity BETWEEN 1 AND 999)
) ENGINE=InnoDB;

CREATE TABLE cart_outbox (
  event_id CHAR(36) PRIMARY KEY,
  event_type VARCHAR(120) NOT NULL,
  aggregate_id CHAR(36) NOT NULL,
  payload JSON NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  published_at TIMESTAMP NULL,
  INDEX idx_cart_outbox_pending (published_at,created_at)
) ENGINE=InnoDB;
