CREATE DATABASE IF NOT EXISTS alibozar_shipping CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE alibozar_shipping;
CREATE TABLE delivery_methods (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, code VARCHAR(40) NOT NULL UNIQUE,
 name VARCHAR(120) NOT NULL, description VARCHAR(255) NULL,
 active BOOLEAN NOT NULL DEFAULT TRUE, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
CREATE TABLE delivery_zones (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, region VARCHAR(100) NOT NULL,
 city VARCHAR(100) NOT NULL, active BOOLEAN NOT NULL DEFAULT TRUE,
 UNIQUE KEY uq_delivery_zone(region,city)
) ENGINE=InnoDB;
CREATE TABLE delivery_rates (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, method_id BIGINT UNSIGNED NOT NULL,
 zone_id BIGINT UNSIGNED NOT NULL, base_fee DECIMAL(14,2) NOT NULL,
 per_kg_fee DECIMAL(14,2) NOT NULL DEFAULT 0, free_from DECIMAL(14,2) NULL,
 eta_min_days SMALLINT UNSIGNED NOT NULL DEFAULT 1, eta_max_days SMALLINT UNSIGNED NOT NULL DEFAULT 3,
 active BOOLEAN NOT NULL DEFAULT TRUE,
 CONSTRAINT fk_rate_method FOREIGN KEY(method_id) REFERENCES delivery_methods(id),
 CONSTRAINT fk_rate_zone FOREIGN KEY(zone_id) REFERENCES delivery_zones(id),
 UNIQUE KEY uq_method_zone(method_id,zone_id)
) ENGINE=InnoDB;
CREATE TABLE couriers (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id BIGINT UNSIGNED NULL UNIQUE,
 full_name VARCHAR(160) NOT NULL, phone VARCHAR(32) NOT NULL,
 vehicle_type VARCHAR(40) NOT NULL DEFAULT 'motorcycle',
 status ENUM('active','inactive','suspended') NOT NULL DEFAULT 'active',
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
CREATE TABLE delivery_jobs (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, public_id CHAR(36) NOT NULL UNIQUE,
 fulfillment_id CHAR(36) NOT NULL, order_id CHAR(36) NOT NULL,
 customer_id BIGINT UNSIGNED NOT NULL, method_code VARCHAR(40) NOT NULL,
 recipient_name VARCHAR(160) NOT NULL, recipient_phone VARCHAR(32) NOT NULL,
 region VARCHAR(100) NOT NULL, city VARCHAR(100) NOT NULL, street_address VARCHAR(255) NOT NULL,
 delivery_note VARCHAR(500) NULL, weight_kg DECIMAL(10,3) NOT NULL DEFAULT 0,
 fee DECIMAL(14,2) NOT NULL, currency CHAR(3) NOT NULL DEFAULT 'UZS',
 status ENUM('created','assigned','picked_up','in_transit','delivered','failed','cancelled') NOT NULL DEFAULT 'created',
 tracking_number VARCHAR(80) NOT NULL UNIQUE, courier_id BIGINT UNSIGNED NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY uq_delivery_fulfillment(fulfillment_id),
 CONSTRAINT fk_job_courier FOREIGN KEY(courier_id) REFERENCES couriers(id),
 INDEX idx_job_customer(customer_id,created_at), INDEX idx_job_status(status,created_at)
) ENGINE=InnoDB;
CREATE TABLE delivery_events (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, job_id BIGINT UNSIGNED NOT NULL,
 status VARCHAR(40) NOT NULL, note VARCHAR(500) NULL, actor_id BIGINT UNSIGNED NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_delivery_event_job FOREIGN KEY(job_id) REFERENCES delivery_jobs(id) ON DELETE CASCADE,
 INDEX idx_delivery_event_job(job_id,created_at)
) ENGINE=InnoDB;
