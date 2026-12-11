ALTER TABLE orders ADD COLUMN cart_hash CHAR(64) NULL AFTER user_id, ADD INDEX idx_orders_cart_hash(user_id, cart_hash, created_at);

