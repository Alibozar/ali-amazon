USE alibozar_catalog;
ALTER TABLE catalog_variants ADD COLUMN warehouse_id VARCHAR(64) NULL AFTER height_mm, ADD INDEX idx_variant_warehouse(warehouse_id,is_active);
