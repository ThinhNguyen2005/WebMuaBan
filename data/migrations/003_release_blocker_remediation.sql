-- Migration 003: Release Blocker Remediation (Reservation State, Reconciliation, Firebase UID & Query Indexes)
-- Idempotent for MySQL 8.0 / 9.1

-- 1. Expand orders.status ENUM cleanly to support expired reservations and manual payment reconciliation
ALTER TABLE `orders`
    MODIFY COLUMN `status` ENUM(
        'pending',
        'confirmed',
        'shipping',
        'delivered',
        'success',
        'failed',
        'cancelled',
        'expired',
        'reconciliation_required'
    ) COLLATE utf8mb4_unicode_ci DEFAULT 'pending';

-- 2. Safely add inventory/coupon tracking & Firebase UID columns plus indexes
DROP PROCEDURE IF EXISTS `sp_apply_migration_003`;
DELIMITER $$
CREATE PROCEDURE `sp_apply_migration_003`()
BEGIN
    DECLARE dbName VARCHAR(128);
    SET dbName = DATABASE();

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = dbName AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'inventory_state'
    ) THEN
        ALTER TABLE `orders`
            ADD COLUMN `inventory_state` ENUM('none','reserved','committed','released')
            COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'none' AFTER `payment_status`;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = dbName AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'coupon_consumed'
    ) THEN
        ALTER TABLE `orders`
            ADD COLUMN `coupon_consumed` TINYINT(1) NOT NULL DEFAULT 0 AFTER `coupon_id`;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = dbName AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'reservation_expires_at'
    ) THEN
        ALTER TABLE `orders`
            ADD COLUMN `reservation_expires_at` DATETIME NULL AFTER `inventory_state`;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = dbName AND TABLE_NAME = 'orders' AND INDEX_NAME = 'idx_orders_reservation_expiry'
    ) THEN
        ALTER TABLE `orders`
            ADD INDEX `idx_orders_reservation_expiry` (`status`, `payment_status`, `reservation_expires_at`);
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = dbName AND TABLE_NAME = 'orders' AND INDEX_NAME = 'idx_orders_buyer_created'
    ) THEN
        ALTER TABLE `orders`
            ADD INDEX `idx_orders_buyer_created` (`buyer_id`, `created_at`);
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = dbName AND TABLE_NAME = 'users' AND COLUMN_NAME = 'firebase_uid'
    ) THEN
        ALTER TABLE `users`
            ADD COLUMN `firebase_uid` VARCHAR(128) COLLATE utf8mb4_unicode_ci NULL AFTER `email_verified_at`;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = dbName AND TABLE_NAME = 'users' AND INDEX_NAME = 'ux_users_firebase_uid'
    ) THEN
        ALTER TABLE `users`
            ADD UNIQUE INDEX `ux_users_firebase_uid` (`firebase_uid`);
    END IF;

    IF EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = dbName AND TABLE_NAME = 'products' AND COLUMN_NAME = 'status'
          AND COLUMN_TYPE NOT LIKE '%''deleted''%'
    ) THEN
        ALTER TABLE `products`
            MODIFY COLUMN `status` ENUM('pending','active','reject','sold','deleted')
            COLLATE utf8mb4_unicode_ci DEFAULT 'pending';
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = dbName AND TABLE_NAME = 'products' AND INDEX_NAME = 'idx_products_status_cat_created'
    ) THEN
        ALTER TABLE `products`
            ADD INDEX `idx_products_status_cat_created` (`status`, `category_id`, `created_at`);
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = dbName AND TABLE_NAME = 'products' AND INDEX_NAME = 'idx_products_status_feat_created'
    ) THEN
        ALTER TABLE `products`
            ADD INDEX `idx_products_status_feat_created` (`status`, `featured`, `created_at`);
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = dbName AND TABLE_NAME = 'messages' AND INDEX_NAME = 'idx_messages_box_sent'
    ) THEN
        ALTER TABLE `messages`
            ADD INDEX `idx_messages_box_sent` (`box_chat_id`, `sent_at`);
    END IF;
END$$
DELIMITER ;

CALL `sp_apply_migration_003`();
DROP PROCEDURE IF EXISTS `sp_apply_migration_003`;

-- 3. Backfill existing orders deterministically without losing state
UPDATE `orders`
SET `inventory_state` = CASE
    WHEN `payment_status` = 'paid' OR `status` IN ('confirmed', 'shipping', 'delivered', 'success') THEN 'committed'
    WHEN `status` IN ('cancelled', 'failed', 'expired', 'reconciliation_required') THEN 'released'
    WHEN `status` = 'pending' AND `payment_method` = 'cod' THEN 'reserved'
    ELSE 'none'
END
WHERE `inventory_state` = 'none';

UPDATE `orders`
SET `coupon_consumed` = 1
WHERE `coupon_id` IS NOT NULL
  AND `status` NOT IN ('cancelled', 'failed', 'expired');
