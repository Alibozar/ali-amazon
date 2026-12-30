USE alibozar_shipping;
ALTER TABLE delivery_jobs
  DROP INDEX uq_delivery_fulfillment,
  ADD INDEX idx_delivery_fulfillment (fulfillment_id),
  ADD COLUMN fulfillment_shipment_id CHAR(36) NULL AFTER fulfillment_id,
  ADD UNIQUE KEY uq_delivery_fulfillment_shipment (fulfillment_shipment_id);
CREATE TABLE shipping_shipment_requests (
  event_id VARCHAR(128) PRIMARY KEY,
  shipment_id CHAR(36) NOT NULL,
  fulfillment_id CHAR(36) NOT NULL,
  order_id CHAR(36) NOT NULL,
  warehouse_id VARCHAR(64) NOT NULL,
  integration_status VARCHAR(40) NOT NULL,
  delivery_job_id BIGINT UNSIGNED NULL,
  details JSON NOT NULL,
  received_at DATETIME(6) NOT NULL,
  updated_at DATETIME(6) NOT NULL,
  UNIQUE KEY uq_shipping_shipment_request (shipment_id),
  CONSTRAINT fk_shipping_shipment_job FOREIGN KEY (delivery_job_id) REFERENCES delivery_jobs(id)
) ENGINE=InnoDB;
ALTER TABLE shipping_fulfillment_events
  MODIFY integration_status ENUM('AWAITING_DELIVERY_DETAILS','AWAITING_SPLIT_SHIPMENTS','DELIVERY_CREATED') NOT NULL;
