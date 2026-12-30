CREATE DATABASE IF NOT EXISTS alibozar_review CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
USE alibozar_review;
CREATE TABLE reviews (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 public_id CHAR(36) NOT NULL UNIQUE,
 product_id BIGINT UNSIGNED NOT NULL,
 seller_id CHAR(36) NULL,
 user_id BIGINT UNSIGNED NOT NULL,
 order_id VARCHAR(100) NULL,
 rating TINYINT UNSIGNED NOT NULL,
 title VARCHAR(160) NULL,
 body TEXT NOT NULL,
 status ENUM('pending','approved','rejected','hidden') NOT NULL DEFAULT 'pending',
 verified_purchase BOOLEAN NOT NULL DEFAULT FALSE,
 helpful_count INT UNSIGNED NOT NULL DEFAULT 0,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY uq_review_user_product(user_id,product_id),
 INDEX idx_review_product_status(product_id,status,created_at),
 INDEX idx_review_seller_status(seller_id,status)
) ENGINE=InnoDB;
CREATE TABLE review_votes (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 review_id BIGINT UNSIGNED NOT NULL,
 user_id BIGINT UNSIGNED NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_review_vote(review_id,user_id),
 CONSTRAINT fk_vote_review FOREIGN KEY(review_id) REFERENCES reviews(id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE review_moderation_audit (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 review_id BIGINT UNSIGNED NOT NULL,
 admin_user_id BIGINT UNSIGNED NOT NULL,
 old_status VARCHAR(20) NOT NULL,
 new_status VARCHAR(20) NOT NULL,
 reason VARCHAR(500) NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_review_audit(review_id,created_at),
 CONSTRAINT fk_audit_review FOREIGN KEY(review_id) REFERENCES reviews(id) ON DELETE CASCADE
) ENGINE=InnoDB;
