ALTER TABLE orders ADD COLUMN cart_hash TEXT;
CREATE INDEX IF NOT EXISTS idx_orders_cart_hash ON orders(user_id, cart_hash, created_at);

