USE alibozar_fulfillment;
ALTER TABLE fulfillment_orders
  ADD COLUMN customer_id BIGINT UNSIGNED NULL AFTER order_id,
  ADD COLUMN order_total DECIMAL(14,2) NULL AFTER customer_id,
  ADD COLUMN currency CHAR(3) NOT NULL DEFAULT 'UZS' AFTER order_total;
CREATE TABLE fulfillment_shipments (
  id CHAR(36) PRIMARY KEY,
  fulfillment_id CHAR(36) NOT NULL,
  warehouse_id VARCHAR(64) NOT NULL,
  shipment_number VARCHAR(80) NOT NULL UNIQUE,
  status VARCHAR(40) NOT NULL DEFAULT 'PENDING_PICKING',
  created_at DATETIME(6) NOT NULL,
  updated_at DATETIME(6) NOT NULL,
  CONSTRAINT fk_fulfillment_shipment_order FOREIGN KEY (fulfillment_id) REFERENCES fulfillment_orders(id),
  UNIQUE KEY uq_fulfillment_warehouse (fulfillment_id, warehouse_id),
  INDEX idx_fulfillment_shipment_status (status, created_at)
) ENGINE=InnoDB;
CREATE TABLE fulfillment_shipment_items (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  shipment_id CHAR(36) NOT NULL,
  fulfillment_item_id BIGINT UNSIGNED NOT NULL,
  quantity INT UNSIGNED NOT NULL,
  created_at DATETIME(6) NOT NULL,
  CONSTRAINT fk_fsi_shipment FOREIGN KEY (shipment_id) REFERENCES fulfillment_shipments(id),
  CONSTRAINT fk_fsi_item FOREIGN KEY (fulfillment_item_id) REFERENCES fulfillment_items(id),
  UNIQUE KEY uq_shipment_fulfillment_item (shipment_id, fulfillment_item_id)
) ENGINE=InnoDB;
ALTER TABLE fulfillment_items ADD COLUMN weight_kg DECIMAL(10,3) NULL AFTER quantity;
ALTER TABLE fulfillment_orders ADD COLUMN split_plan_hash CHAR(64) NULL AFTER currency;
