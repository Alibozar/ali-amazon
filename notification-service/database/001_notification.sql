CREATE DATABASE IF NOT EXISTS alibozar_notification CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE alibozar_notification;
CREATE TABLE notification_messages (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id BIGINT UNSIGNED NOT NULL,
 channel ENUM('email','sms','telegram','in_app') NOT NULL,
 recipient VARCHAR(190) NOT NULL,
 template_key VARCHAR(100) NOT NULL,
 subject VARCHAR(190) NULL,
 body TEXT NOT NULL,
 payload JSON NULL,
 status ENUM('queued','processing','simulated','failed') NOT NULL DEFAULT 'queued',
 idempotency_key VARCHAR(120) NULL,
 attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
 last_error VARCHAR(500) NULL,
 available_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 processed_at TIMESTAMP NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY uq_notification_idempotency (user_id,idempotency_key),
 INDEX idx_notification_queue (status,available_at,id),
 INDEX idx_notification_user (user_id,id)
) ENGINE=InnoDB;
CREATE TABLE notification_preferences (
 user_id BIGINT UNSIGNED PRIMARY KEY,
 email_enabled BOOLEAN NOT NULL DEFAULT TRUE,
 sms_enabled BOOLEAN NOT NULL DEFAULT TRUE,
 telegram_enabled BOOLEAN NOT NULL DEFAULT TRUE,
 in_app_enabled BOOLEAN NOT NULL DEFAULT TRUE,
 marketing_enabled BOOLEAN NOT NULL DEFAULT FALSE,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;
