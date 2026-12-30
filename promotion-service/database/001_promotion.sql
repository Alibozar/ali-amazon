CREATE DATABASE IF NOT EXISTS alibozar_promotion CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
USE alibozar_promotion;
CREATE TABLE promotion_campaigns (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 public_id CHAR(36) NOT NULL UNIQUE,
 name VARCHAR(180) NOT NULL,
 description TEXT NULL,
 status ENUM('draft','active','paused','ended') NOT NULL DEFAULT 'draft',
 starts_at DATETIME NOT NULL,
 ends_at DATETIME NOT NULL,
 created_by BIGINT UNSIGNED NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 INDEX idx_campaign_status_dates(status,starts_at,ends_at)
) ENGINE=InnoDB;
CREATE TABLE promotion_coupons (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 campaign_id BIGINT UNSIGNED NOT NULL,
 code VARCHAR(64) NOT NULL UNIQUE,
 discount_type ENUM('fixed','percent') NOT NULL,
 fixed_amount_uzs BIGINT UNSIGNED NULL,
 percent_bps SMALLINT UNSIGNED NULL,
 max_discount_uzs BIGINT UNSIGNED NULL,
 min_order_uzs BIGINT UNSIGNED NOT NULL DEFAULT 0,
 usage_limit BIGINT UNSIGNED NULL,
 per_user_limit INT UNSIGNED NOT NULL DEFAULT 1,
 usage_count BIGINT UNSIGNED NOT NULL DEFAULT 0,
 is_active BOOLEAN NOT NULL DEFAULT TRUE,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_coupon_campaign FOREIGN KEY(campaign_id) REFERENCES promotion_campaigns(id) ON DELETE RESTRICT,
 INDEX idx_coupon_campaign(campaign_id,is_active)
) ENGINE=InnoDB;
CREATE TABLE promotion_redemptions (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 coupon_id BIGINT UNSIGNED NOT NULL,
 campaign_id BIGINT UNSIGNED NOT NULL,
 user_id BIGINT UNSIGNED NOT NULL,
 order_id VARCHAR(100) NOT NULL,
 subtotal_uzs BIGINT UNSIGNED NOT NULL,
 discount_uzs BIGINT UNSIGNED NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_coupon_order(coupon_id,order_id),
 INDEX idx_redemption_user_coupon(user_id,coupon_id),
 CONSTRAINT fk_redemption_coupon FOREIGN KEY(coupon_id) REFERENCES promotion_coupons(id) ON DELETE RESTRICT,
 CONSTRAINT fk_redemption_campaign FOREIGN KEY(campaign_id) REFERENCES promotion_campaigns(id) ON DELETE RESTRICT
) ENGINE=InnoDB;
