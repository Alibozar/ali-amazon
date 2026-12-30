USE alibozar_fulfillment;
ALTER TABLE fulfillment_items
  ADD COLUMN sku VARCHAR(80) NULL AFTER variant_id,
  ADD COLUMN barcode VARCHAR(128) NULL AFTER sku;

ALTER TABLE fulfillment_shipments ADD COLUMN picking_status VARCHAR(24) NOT NULL DEFAULT 'PENDING' AFTER status;
ALTER TABLE fulfillment_shipment_items ADD COLUMN picked_quantity INT UNSIGNED NOT NULL DEFAULT 0 AFTER quantity, ADD COLUMN packed_quantity INT UNSIGNED NOT NULL DEFAULT 0 AFTER picked_quantity;
ALTER TABLE fulfillment_packages ADD COLUMN shipment_id CHAR(36) NULL AFTER fulfillment_id, ADD CONSTRAINT fk_package_shipment FOREIGN KEY (shipment_id) REFERENCES fulfillment_shipments(id);

CREATE TABLE fulfillment_picking_tasks (
  id CHAR(36) PRIMARY KEY,
  shipment_id CHAR(36) NOT NULL,
  warehouse_id VARCHAR(64) NOT NULL,
  status VARCHAR(24) NOT NULL DEFAULT 'OPEN',
  assigned_to VARCHAR(128) NULL,
  started_at DATETIME(6) NULL,
  completed_at DATETIME(6) NULL,
  created_at DATETIME(6) NOT NULL,
  updated_at DATETIME(6) NOT NULL,
  CONSTRAINT fk_pick_task_shipment FOREIGN KEY (shipment_id) REFERENCES fulfillment_shipments(id),
  UNIQUE KEY uq_pick_task_shipment (shipment_id),
  INDEX idx_pick_task_queue (warehouse_id,status,created_at)
) ENGINE=InnoDB;

CREATE TABLE fulfillment_pick_scans (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  task_id CHAR(36) NOT NULL,
  fulfillment_item_id BIGINT UNSIGNED NOT NULL,
  barcode VARCHAR(128) NOT NULL,
  quantity INT UNSIGNED NOT NULL,
  scanned_by VARCHAR(128) NOT NULL,
  scanned_at DATETIME(6) NOT NULL,
  CONSTRAINT fk_pick_scan_task FOREIGN KEY (task_id) REFERENCES fulfillment_picking_tasks(id),
  CONSTRAINT fk_pick_scan_item FOREIGN KEY (fulfillment_item_id) REFERENCES fulfillment_items(id),
  INDEX idx_pick_scan_task (task_id,scanned_at)
) ENGINE=InnoDB;

CREATE TABLE fulfillment_package_items (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  package_id CHAR(36) NOT NULL,
  fulfillment_item_id BIGINT UNSIGNED NOT NULL,
  shipment_item_id BIGINT UNSIGNED NOT NULL,
  quantity INT UNSIGNED NOT NULL,
  created_at DATETIME(6) NOT NULL,
  CONSTRAINT fk_package_item_package FOREIGN KEY (package_id) REFERENCES fulfillment_packages(id),
  CONSTRAINT fk_package_item_fulfillment_item FOREIGN KEY (fulfillment_item_id) REFERENCES fulfillment_items(id),
  CONSTRAINT fk_package_item_shipment_item FOREIGN KEY (shipment_item_id) REFERENCES fulfillment_shipment_items(id),
  UNIQUE KEY uq_package_shipment_item (package_id,shipment_item_id)
) ENGINE=InnoDB;

CREATE TABLE fulfillment_pack_scans (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  package_id CHAR(36) NOT NULL,
  fulfillment_item_id BIGINT UNSIGNED NOT NULL,
  shipment_item_id BIGINT UNSIGNED NOT NULL,
  barcode VARCHAR(128) NOT NULL,
  quantity INT UNSIGNED NOT NULL,
  scanned_by VARCHAR(128) NOT NULL,
  scanned_at DATETIME(6) NOT NULL,
  CONSTRAINT fk_pack_scan_package FOREIGN KEY (package_id) REFERENCES fulfillment_packages(id),
  CONSTRAINT fk_pack_scan_item FOREIGN KEY (fulfillment_item_id) REFERENCES fulfillment_items(id),
  CONSTRAINT fk_pack_scan_shipment_item FOREIGN KEY (shipment_item_id) REFERENCES fulfillment_shipment_items(id),
  INDEX idx_pack_scan_package (package_id,scanned_at)
) ENGINE=InnoDB;
