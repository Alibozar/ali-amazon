CREATE DATABASE IF NOT EXISTS alibozar_analytics CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE alibozar_analytics;
CREATE TABLE analytics_events (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 event_id VARCHAR(128) NOT NULL UNIQUE,
 event_type VARCHAR(100) NOT NULL,
 order_id VARCHAR(64) NULL,
 customer_id BIGINT UNSIGNED NULL,
 seller_id BIGINT UNSIGNED NULL,
 product_id VARCHAR(100) NULL,
 quantity INT UNSIGNED NOT NULL DEFAULT 0,
 amount DECIMAL(16,2) NOT NULL DEFAULT 0,
 currency CHAR(3) NOT NULL DEFAULT 'UZS',
 payload JSON NOT NULL,
 occurred_at DATETIME(6) NOT NULL,
 received_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_analytics_type_time(event_type,occurred_at),
 INDEX idx_analytics_order(order_id),
 INDEX idx_analytics_seller_time(seller_id,occurred_at),
 INDEX idx_analytics_product_time(product_id,occurred_at),
 INDEX idx_analytics_customer_time(customer_id,occurred_at)
) ENGINE=InnoDB;
CREATE TABLE analytics_daily_snapshots (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 metric_date DATE NOT NULL,
 metric_key VARCHAR(80) NOT NULL,
 dimension_key VARCHAR(120) NOT NULL DEFAULT '',
 metric_value DECIMAL(18,2) NOT NULL DEFAULT 0,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 UNIQUE KEY uq_daily_metric(metric_date,metric_key,dimension_key)
) ENGINE=InnoDB;
CREATE TABLE analytics_ingestion_failures (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 event_id VARCHAR(128) NULL,
 reason VARCHAR(255) NOT NULL,
 payload JSON NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
