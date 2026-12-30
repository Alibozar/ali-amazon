USE alibozar_checkout;
ALTER TABLE checkout_sessions
  ADD COLUMN shipping_address_id BIGINT UNSIGNED NULL AFTER shipping_amount,
  ADD COLUMN shipping_method VARCHAR(40) NULL AFTER shipping_address_id,
  ADD COLUMN shipping_quote JSON NULL AFTER shipping_method;
