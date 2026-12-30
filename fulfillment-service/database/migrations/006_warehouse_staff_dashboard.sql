USE alibozar_fulfillment;
CREATE TABLE fulfillment_warehouse_staff (
  id CHAR(36) PRIMARY KEY,
  identity_user_id VARCHAR(128) NULL,
  warehouse_id VARCHAR(64) NOT NULL,
  display_name VARCHAR(120) NOT NULL,
  role ENUM('OPERATOR','PICKER','PACKER','SUPERVISOR') NOT NULL DEFAULT 'OPERATOR',
  status ENUM('ACTIVE','INACTIVE') NOT NULL DEFAULT 'ACTIVE',
  created_at DATETIME(6) NOT NULL,
  updated_at DATETIME(6) NOT NULL,
  UNIQUE KEY uq_fulfillment_staff_identity_warehouse(identity_user_id,warehouse_id),
  INDEX idx_fulfillment_staff_warehouse_status(warehouse_id,status,role)
) ENGINE=InnoDB;
ALTER TABLE fulfillment_picking_tasks
  ADD INDEX idx_fulfillment_picking_assignee(assigned_to,status,updated_at);
