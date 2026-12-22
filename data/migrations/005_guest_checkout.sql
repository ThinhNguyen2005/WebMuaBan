SET NAMES utf8mb4;
DELIMITER //
CREATE PROCEDURE migrate_guest_checkout()
BEGIN
  IF EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='carts' AND column_name='user_id' AND is_nullable='NO') THEN
    ALTER TABLE carts MODIFY user_id INT NULL;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='carts' AND column_name='guest_token') THEN
    ALTER TABLE carts ADD COLUMN guest_token CHAR(64) NULL;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='carts' AND index_name='uq_carts_guest_token') THEN
    ALTER TABLE carts ADD UNIQUE KEY uq_carts_guest_token (guest_token);
  END IF;
  IF EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='orders' AND column_name='buyer_id' AND is_nullable='NO') THEN
    ALTER TABLE orders MODIFY buyer_id INT NULL;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='orders' AND column_name='recipient_name') THEN
    ALTER TABLE orders ADD COLUMN recipient_name VARCHAR(160) NULL;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='orders' AND column_name='recipient_phone') THEN
    ALTER TABLE orders ADD COLUMN recipient_phone VARCHAR(32) NULL;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='orders' AND column_name='recipient_phone_normalized') THEN
    ALTER TABLE orders ADD COLUMN recipient_phone_normalized VARCHAR(16) NULL;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='orders' AND index_name='idx_orders_guest_lookup') THEN
    ALTER TABLE orders ADD KEY idx_orders_guest_lookup (order_number, recipient_phone_normalized);
  END IF;
END//
DELIMITER ;
CALL migrate_guest_checkout();
DROP PROCEDURE migrate_guest_checkout;
