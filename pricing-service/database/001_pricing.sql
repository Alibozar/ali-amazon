CREATE DATABASE IF NOT EXISTS alibozar_pricing CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
USE alibozar_pricing;

CREATE TABLE product_prices (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_id CHAR(36) NOT NULL,
  variant_id CHAR(36) NULL,
  seller_id CHAR(36) NOT NULL,
  currency CHAR(3) NOT NULL DEFAULT 'UZS',
  amount DECIMAL(18,2) NOT NULL,
  compare_at_amount DECIMAL(18,2) NULL,
  is_active BOOLEAN NOT NULL DEFAULT TRUE,
  valid_from DATETIME NOT NULL,
  valid_until DATETIME NULL,
  version INT UNSIGNED NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_price_product_active (product_id,is_active,valid_from,valid_until),
  INDEX idx_price_seller (seller_id),
  CONSTRAINT chk_price_amount CHECK (amount >= 0),
  CONSTRAINT chk_compare_amount CHECK (compare_at_amount IS NULL OR compare_at_amount >= amount)
) ENGINE=InnoDB;

CREATE TABLE pricing_promotions (
  id CHAR(36) PRIMARY KEY,
  code VARCHAR(64) NOT NULL UNIQUE,
  name VARCHAR(180) NOT NULL,
  discount_type ENUM('PERCENT','FIXED') NOT NULL,
  discount_value DECIMAL(18,2) NOT NULL,
  currency CHAR(3) NULL,
  starts_at DATETIME NOT NULL,
  ends_at DATETIME NOT NULL,
  min_order_amount DECIMAL(18,2) NOT NULL DEFAULT 0,
  max_discount_amount DECIMAL(18,2) NULL,
  usage_limit INT UNSIGNED NULL,
  usage_count INT UNSIGNED NOT NULL DEFAULT 0,
  status ENUM('DRAFT','ACTIVE','PAUSED','EXPIRED') NOT NULL DEFAULT 'DRAFT',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT chk_promo_value CHECK (discount_value > 0),
  INDEX idx_promo_active (status,starts_at,ends_at)
) ENGINE=InnoDB;

CREATE TABLE price_history (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  price_id BIGINT UNSIGNED NOT NULL,
  old_amount DECIMAL(18,2) NULL,
  new_amount DECIMAL(18,2) NOT NULL,
  changed_by VARCHAR(120) NULL,
  reason VARCHAR(255) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_price_history (price_id,created_at)
) ENGINE=InnoDB;

CREATE TABLE pricing_outbox (
  event_id CHAR(36) PRIMARY KEY,
  event_type VARCHAR(120) NOT NULL,
  aggregate_id CHAR(36) NOT NULL,
  payload JSON NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  published_at TIMESTAMP NULL,
  INDEX idx_pricing_outbox_pending (published_at,created_at)
) ENGINE=InnoDB;
