CREATE DATABASE IF NOT EXISTS alibozar_finance CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE alibozar_finance;
CREATE TABLE IF NOT EXISTS seller_accounts (
 seller_user_id BIGINT UNSIGNED PRIMARY KEY,
 status ENUM('active','suspended','closed') NOT NULL DEFAULT 'active',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS commission_policies (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 seller_user_id BIGINT UNSIGNED NULL,
 category_id VARCHAR(100) NULL,
 commission_percent DECIMAL(5,2) NOT NULL,
 active TINYINT(1) NOT NULL DEFAULT 1,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_commission_lookup(active,seller_user_id,category_id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS sales (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 order_id VARCHAR(100) NOT NULL,
 seller_user_id BIGINT UNSIGNED NOT NULL,
 category_id VARCHAR(100) NULL,
 gross_amount DECIMAL(14,2) NOT NULL,
 commission_percent DECIMAL(5,2) NOT NULL,
 currency CHAR(3) NOT NULL DEFAULT 'UZS',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_sale_order_seller(order_id,seller_user_id),
 INDEX idx_sales_seller_date(seller_user_id,created_at)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS finance_ledger (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 seller_user_id BIGINT UNSIGNED NOT NULL,
 entry_type ENUM('sale','commission','payout','adjustment','refund') NOT NULL,
 reference_type VARCHAR(40) NOT NULL,
 reference_id BIGINT UNSIGNED NOT NULL,
 credit_amount DECIMAL(14,2) NOT NULL DEFAULT 0,
 debit_amount DECIMAL(14,2) NOT NULL DEFAULT 0,
 currency CHAR(3) NOT NULL DEFAULT 'UZS',
 note VARCHAR(500) NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_ledger_seller_id(seller_user_id,id),
 INDEX idx_ledger_reference(reference_type,reference_id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS payout_requests (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 seller_user_id BIGINT UNSIGNED NOT NULL,
 amount DECIMAL(14,2) NOT NULL,
 currency CHAR(3) NOT NULL DEFAULT 'UZS',
 bank_account_ref VARCHAR(190) NOT NULL,
 status ENUM('pending','approved','rejected','settled') NOT NULL DEFAULT 'pending',
 admin_note VARCHAR(1000) NULL,
 reviewed_by BIGINT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 settled_at DATETIME NULL,
 INDEX idx_payout_seller_status(seller_user_id,status),
 INDEX idx_payout_status_date(status,created_at)
) ENGINE=InnoDB;
INSERT INTO commission_policies(seller_user_id,category_id,commission_percent,active)
SELECT NULL,NULL,10.00,1 WHERE NOT EXISTS (SELECT 1 FROM commission_policies WHERE seller_user_id IS NULL AND category_id IS NULL AND active=1);
