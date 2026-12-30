-- Phase 41: warehouse allocation priority. Apply after the WMS base schema.
CREATE TABLE warehouse_allocation_rules (
  warehouse_id VARCHAR(64) NOT NULL PRIMARY KEY,
  priority INT NOT NULL DEFAULT 1000,
  enabled TINYINT(1) NOT NULL DEFAULT 1,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_warehouse_allocation_priority(enabled, priority, warehouse_id)
) ENGINE=InnoDB;
