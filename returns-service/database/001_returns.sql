CREATE DATABASE IF NOT EXISTS alibozar_returns CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
USE alibozar_returns;
CREATE TABLE return_requests (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 public_id CHAR(36) NOT NULL UNIQUE,
 order_id CHAR(36) NOT NULL,
 order_item_ref VARCHAR(64) NOT NULL,
 customer_id VARCHAR(64) NOT NULL,
 product_id VARCHAR(64) NOT NULL,
 quantity INT UNSIGNED NOT NULL,
 reason_code VARCHAR(60) NOT NULL,
 customer_note VARCHAR(1000) NULL,
 status ENUM('requested','approved','rejected','in_transit','received','inspected','refund_pending','refunded','closed') NOT NULL DEFAULT 'requested',
 admin_note VARCHAR(1000) NULL,
 reviewed_by BIGINT UNSIGNED NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY uq_return_item_request(order_id,order_item_ref,customer_id),
 INDEX idx_return_customer(customer_id,created_at),
 INDEX idx_return_status(status,created_at)
) ENGINE=InnoDB;
CREATE TABLE return_status_history (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 return_id BIGINT UNSIGNED NOT NULL,
 from_status VARCHAR(32) NULL,
 to_status VARCHAR(32) NOT NULL,
 actor_user_id BIGINT UNSIGNED NOT NULL,
 note VARCHAR(1000) NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_return_history FOREIGN KEY(return_id) REFERENCES return_requests(id) ON DELETE CASCADE,
 INDEX idx_return_history(return_id,created_at)
) ENGINE=InnoDB;
CREATE TABLE refund_records (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 public_id CHAR(36) NOT NULL UNIQUE,
 return_id BIGINT UNSIGNED NOT NULL,
 order_id CHAR(36) NOT NULL,
 payment_intent_id CHAR(36) NULL,
 amount DECIMAL(18,2) NOT NULL,
 currency CHAR(3) NOT NULL,
 status ENUM('pending','submitted_to_provider','completed','failed','cancelled') NOT NULL DEFAULT 'pending',
 provider_reference VARCHAR(128) NULL,
 failure_reason VARCHAR(500) NULL,
 created_by BIGINT UNSIGNED NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY uq_refund_return(return_id),
 CONSTRAINT fk_refund_return FOREIGN KEY(return_id) REFERENCES return_requests(id),
 INDEX idx_refund_order(order_id,status)
) ENGINE=InnoDB;
