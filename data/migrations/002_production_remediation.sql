-- Migration 002: Production Remediation (InnoDB Conversion, Order Reconciliation & Notification Reads)
-- Idempotent for MySQL 8.0 / 9.1

-- 1. Convert MyISAM tables to InnoDB + utf8mb4_unicode_ci for transaction & row-lock support
ALTER TABLE `coupons` ENGINE=InnoDB, CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE `notification_queue` ENGINE=InnoDB, CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE `notification_templates` ENGINE=InnoDB, CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE `notification_settings` ENGINE=InnoDB, CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
ALTER TABLE `theme_presets` ENGINE=InnoDB, CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- 2. Align ENUM definitions with full order & product lifecycles
ALTER TABLE `orders`
    MODIFY COLUMN `status` ENUM('pending','confirmed','shipping','delivered','success','failed','cancelled') COLLATE utf8mb4_unicode_ci DEFAULT 'pending',
    MODIFY COLUMN `payment_status` ENUM('pending','paid','failed','refunded') COLLATE utf8mb4_unicode_ci DEFAULT 'pending';

ALTER TABLE `products`
    MODIFY COLUMN `status` ENUM('pending','active','reject','rejected','sold','inactive','deleted') COLLATE utf8mb4_unicode_ci DEFAULT 'pending';

-- 3. Safely add missing schema columns only if absent
DROP PROCEDURE IF EXISTS `sp_apply_migration_002`;
DELIMITER $$
CREATE PROCEDURE `sp_apply_migration_002`()
BEGIN
    DECLARE dbName VARCHAR(128);
    SET dbName = DATABASE();

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = dbName AND TABLE_NAME = 'user_logs' AND COLUMN_NAME = 'details'
    ) THEN
        ALTER TABLE `user_logs` ADD COLUMN `details` TEXT COLLATE utf8mb4_unicode_ci NULL AFTER `description`;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = dbName AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'subtotal_amount'
    ) THEN
        ALTER TABLE `orders` ADD COLUMN `subtotal_amount` DECIMAL(15,0) NULL AFTER `buyer_id`;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = dbName AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'coupon_id'
    ) THEN
        ALTER TABLE `orders` ADD COLUMN `coupon_id` INT NULL AFTER `subtotal_amount`;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = dbName AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'coupon_code'
    ) THEN
        ALTER TABLE `orders` ADD COLUMN `coupon_code` VARCHAR(50) COLLATE utf8mb4_unicode_ci NULL AFTER `coupon_id`;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = dbName AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'discount_amount'
    ) THEN
        ALTER TABLE `orders` ADD COLUMN `discount_amount` DECIMAL(15,0) NOT NULL DEFAULT 0 AFTER `coupon_code`;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = dbName AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'shipping_address'
    ) THEN
        ALTER TABLE `orders` ADD COLUMN `shipping_address` TEXT COLLATE utf8mb4_unicode_ci NULL AFTER `discount_amount`;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = dbName AND TABLE_NAME = 'orders' AND COLUMN_NAME = 'shipping_phone'
    ) THEN
        ALTER TABLE `orders` ADD COLUMN `shipping_phone` VARCHAR(25) COLLATE utf8mb4_unicode_ci NULL AFTER `shipping_address`;
    END IF;

    IF NOT EXISTS (
        SELECT 1 FROM information_schema.STATISTICS
        WHERE TABLE_SCHEMA = dbName AND TABLE_NAME = 'orders' AND INDEX_NAME = 'idx_orders_buyer_coupon'
    ) THEN
        ALTER TABLE `orders` ADD INDEX `idx_orders_buyer_coupon` (`buyer_id`, `coupon_id`);
    END IF;
END$$
DELIMITER ;

CALL `sp_apply_migration_002`();
DROP PROCEDURE IF EXISTS `sp_apply_migration_002`;

-- Backfill subtotal_amount on existing historical orders
UPDATE `orders`
SET `subtotal_amount` = `total_amount` + COALESCE(`discount_amount`, 0)
WHERE `subtotal_amount` IS NULL;

-- 4. Per-user read/delete tracking for broadcast notifications (user_id IS NULL)
CREATE TABLE IF NOT EXISTS `notification_reads` (
    `notification_id` INT NOT NULL,
    `user_id` INT NOT NULL,
    `is_read` TINYINT(1) NOT NULL DEFAULT 1,
    `is_deleted` TINYINT(1) NOT NULL DEFAULT 0,
    `read_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`notification_id`, `user_id`),
    KEY `idx_nr_user` (`user_id`, `is_deleted`),
    CONSTRAINT `fk_nr_notification` FOREIGN KEY (`notification_id`) REFERENCES `notifications` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_nr_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
