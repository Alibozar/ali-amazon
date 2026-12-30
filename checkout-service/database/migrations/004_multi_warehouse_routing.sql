USE alibozar_checkout;
ALTER TABLE checkout_lines ADD COLUMN warehouse_candidates JSON NULL AFTER warehouse_id, ADD COLUMN allocation_mode ENUM('single','multi') NOT NULL DEFAULT 'single' AFTER warehouse_candidates;
