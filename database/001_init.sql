CREATE TABLE inventory_balances (
  variant_id VARCHAR(64) NOT NULL, warehouse_id VARCHAR(64) NOT NULL,
  quantity_total BIGINT UNSIGNED NOT NULL DEFAULT 0,
  quantity_reserved BIGINT UNSIGNED NOT NULL DEFAULT 0,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (variant_id, warehouse_id),
  CONSTRAINT chk_inventory_reserved CHECK (quantity_reserved <= quantity_total)
) ENGINE=InnoDB;

CREATE TABLE reservations (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  variant_id VARCHAR(64) NOT NULL, warehouse_id VARCHAR(64) NOT NULL,
  cart_ref VARCHAR(128) NOT NULL, quantity INT UNSIGNED NOT NULL,
  status ENUM('active','released','expired','committed') NOT NULL DEFAULT 'active',
  expires_at DATETIME NOT NULL, released_at DATETIME NULL,
  idempotency_key VARCHAR(128) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_reservation_expiry(status,expires_at),
  INDEX idx_reservation_cart(cart_ref,variant_id,status),
  UNIQUE KEY uq_reservation_idempotency(idempotency_key)
) ENGINE=InnoDB;
