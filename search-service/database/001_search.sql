CREATE DATABASE IF NOT EXISTS alibozar_search CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
USE alibozar_search;
CREATE TABLE search_event_inbox (
 event_id CHAR(36) PRIMARY KEY, event_type VARCHAR(120) NOT NULL,
 processed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
CREATE TABLE search_index_failures (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, event_id CHAR(36) NOT NULL,
 event_type VARCHAR(120) NOT NULL, error_message VARCHAR(1000) NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_search_failures_created (created_at)
) ENGINE=InnoDB;
