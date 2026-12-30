USE alibozar_order;
ALTER TABLE orders ADD COLUMN shipping_amount DECIMAL(18,2) NOT NULL DEFAULT 0 AFTER subtotal, ADD COLUMN checkout_id CHAR(36) NULL AFTER customer_id, ADD UNIQUE KEY uq_orders_checkout_id (checkout_id);
