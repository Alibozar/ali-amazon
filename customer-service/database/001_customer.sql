CREATE DATABASE IF NOT EXISTS alibozar_customer CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE alibozar_customer;
CREATE TABLE customer_profiles (
  user_id BIGINT UNSIGNED PRIMARY KEY,
  full_name VARCHAR(160) NULL,
  phone VARCHAR(32) NULL,
  birth_date DATE NULL,
  preferred_language VARCHAR(8) NOT NULL DEFAULT 'uz',
  marketing_consent BOOLEAN NOT NULL DEFAULT FALSE,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;
CREATE TABLE customer_addresses (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  label VARCHAR(60) NOT NULL DEFAULT 'Uy',
  recipient_name VARCHAR(160) NOT NULL,
  phone VARCHAR(32) NOT NULL,
  region VARCHAR(100) NOT NULL,
  city VARCHAR(100) NOT NULL,
  street_address VARCHAR(255) NOT NULL,
  postal_code VARCHAR(20) NULL,
  delivery_note VARCHAR(500) NULL,
  is_default BOOLEAN NOT NULL DEFAULT FALSE,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_customer_addresses_user (user_id,id),
  CONSTRAINT fk_customer_address_user FOREIGN KEY (user_id) REFERENCES customer_profiles(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE wishlist_items (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  product_id VARCHAR(100) NOT NULL,
  variant_id VARCHAR(100) NULL,
  note VARCHAR(255) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_wishlist_product (user_id,product_id,variant_id),
  INDEX idx_wishlist_user (user_id,id),
  CONSTRAINT fk_wishlist_user FOREIGN KEY (user_id) REFERENCES customer_profiles(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE support_tickets (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  subject VARCHAR(180) NOT NULL,
  category VARCHAR(40) NOT NULL DEFAULT 'general',
  message TEXT NOT NULL,
  status ENUM('open','in_progress','resolved','closed') NOT NULL DEFAULT 'open',
  priority ENUM('low','normal','high') NOT NULL DEFAULT 'normal',
  admin_note TEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_support_status (status,created_at),
  INDEX idx_support_user (user_id,created_at),
  CONSTRAINT fk_support_user FOREIGN KEY (user_id) REFERENCES customer_profiles(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;
CREATE TABLE customer_activity (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  activity_type VARCHAR(60) NOT NULL,
  reference_id VARCHAR(100) NULL,
  metadata JSON NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_activity_user (user_id,created_at),
  CONSTRAINT fk_activity_user FOREIGN KEY (user_id) REFERENCES customer_profiles(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;
