CREATE DATABASE IF NOT EXISTS alibozar_media CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE alibozar_media;
CREATE TABLE media_objects (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 owner_user_id BIGINT UNSIGNED NOT NULL,
 purpose ENUM('product_image','seller_document','support_attachment','general') NOT NULL DEFAULT 'general',
 original_name VARCHAR(255) NOT NULL,
 storage_key CHAR(64) NOT NULL UNIQUE,
 mime_type VARCHAR(100) NOT NULL,
 extension VARCHAR(12) NOT NULL,
 size_bytes BIGINT UNSIGNED NOT NULL,
 sha256 CHAR(64) NOT NULL,
 visibility ENUM('private','public') NOT NULL DEFAULT 'private',
 status ENUM('active','deleted','quarantined') NOT NULL DEFAULT 'active',
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 deleted_at TIMESTAMP NULL,
 INDEX idx_media_owner (owner_user_id,status,created_at),
 INDEX idx_media_purpose (purpose,status,created_at)
) ENGINE=InnoDB;
