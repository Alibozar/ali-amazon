CREATE DATABASE IF NOT EXISTS alibozar_seller CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE alibozar_seller;
CREATE TABLE IF NOT EXISTS seller_applications (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id BIGINT UNSIGNED NOT NULL,
 seller_type ENUM('legal_entity','yatt','individual') NOT NULL,
 legal_name VARCHAR(190) NOT NULL,
 tax_id VARCHAR(40) NOT NULL,
 phone VARCHAR(40) NOT NULL,
 address VARCHAR(500) NOT NULL,
 status ENUM('pending','approved','rejected','suspended') NOT NULL DEFAULT 'pending',
 review_note VARCHAR(1000) NULL,
 submitted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 reviewed_at DATETIME NULL,
 reviewed_by BIGINT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY uq_seller_user(user_id),
 INDEX idx_seller_status_submitted(status,submitted_at)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS seller_documents (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 application_id BIGINT UNSIGNED NOT NULL,
 document_type ENUM('registration_certificate','tax_certificate','passport_or_id','yatt_certificate','bank_details','other') NOT NULL,
 storage_key VARCHAR(500) NOT NULL,
 original_name VARCHAR(190) NULL,
 mime_type VARCHAR(100) NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_seller_document_application FOREIGN KEY(application_id) REFERENCES seller_applications(id) ON DELETE CASCADE,
 INDEX idx_seller_docs_application(application_id)
) ENGINE=InnoDB;
