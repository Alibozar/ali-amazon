USE alibozar_checkout;
ALTER TABLE checkout_sessions ADD COLUMN shipping_address_snapshot JSON NULL AFTER shipping_quote;
ALTER TABLE checkout_lines ADD COLUMN warehouse_id VARCHAR(64) NULL AFTER price_version, ADD COLUMN product_name VARCHAR(255) NULL AFTER warehouse_id, ADD COLUMN sku VARCHAR(100) NULL AFTER product_name;
