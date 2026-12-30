-- Phase 35: persist all WMS reservation IDs for multi-line orders.
ALTER TABLE sagas ADD COLUMN reservation_ids JSON NULL AFTER reservation_id;
