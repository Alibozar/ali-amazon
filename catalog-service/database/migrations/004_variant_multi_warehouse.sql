USE alibozar_catalog;
CREATE TABLE catalog_variant_warehouses (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 variant_id BIGINT UNSIGNED NOT NULL,
 warehouse_id VARCHAR(64) NOT NULL,
 priority INT NOT NULL DEFAULT 100,
 region VARCHAR(120) NULL,
 city VARCHAR(120) NULL,
 is_active BOOLEAN NOT NULL DEFAULT TRUE,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY uq_variant_warehouse(variant_id,warehouse_id),
 INDEX idx_variant_route(variant_id,is_active,priority),
 CONSTRAINT fk_variant_warehouse_variant FOREIGN KEY(variant_id) REFERENCES catalog_variants(id) ON DELETE CASCADE
) ENGINE=InnoDB;
INSERT INTO catalog_variant_warehouses(variant_id,warehouse_id,priority)
 SELECT id,warehouse_id,100 FROM catalog_variants WHERE warehouse_id IS NOT NULL AND warehouse_id<>'';
