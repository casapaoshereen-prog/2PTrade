-- Run once on an existing 2PTrade database to enable the PWA + Web Push
-- features. Fresh installs can import database/schema.sql instead.
-- Safe to run more than once.

ALTER TABLE `orders`
  MODIFY COLUMN `status`
  ENUM('Pending','Confirmed','Processing','Ready','Completed','Cancelled')
  NOT NULL DEFAULT 'Pending';

-- Recipient full name collected on checkout. Added conditionally because
-- MySQL and TiDB do not support ADD COLUMN ... IF NOT EXISTS.
SET @pt_add_orders_full_name = (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'orders'
      AND COLUMN_NAME = 'full_name'
);
SET @pt_orders_full_name_sql = IF(
    @pt_add_orders_full_name = 0,
    'ALTER TABLE `orders` ADD COLUMN `full_name` VARCHAR(150) NOT NULL DEFAULT '''' AFTER `customer_id`',
    'SELECT 1'
);
PREPARE pt_orders_full_name_stmt FROM @pt_orders_full_name_sql;
EXECUTE pt_orders_full_name_stmt;
DEALLOCATE PREPARE pt_orders_full_name_stmt;

CREATE TABLE IF NOT EXISTS `push_subscriptions` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT NOT NULL,
    `endpoint` TEXT NOT NULL,
    `p256dh` TEXT NOT NULL,
    `auth` TEXT NOT NULL,
    `created_at` DATETIME NOT NULL,
    UNIQUE KEY `uniq_push_subscription` (`user_id`, `endpoint`(191))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `offline_action_keys` (
    `idempotency_key` VARCHAR(64) NOT NULL PRIMARY KEY,
    `kind` VARCHAR(32) NOT NULL,
    `ref_id` BIGINT NOT NULL DEFAULT 0,
    `created_at` DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `offline_order_keys` (
    `idempotency_key` VARCHAR(64) NOT NULL PRIMARY KEY,
    `order_id` BIGINT NOT NULL,
    `customer_id` INT NOT NULL,
    `created_at` DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Customer-scoped backstop for idempotency keys. The primary key already
-- globally guarantees uniqueness; this is added conditionally because MySQL
-- and TiDB do not support ADD UNIQUE KEY ... IF NOT EXISTS.
SET @pt_add_offline_order_key_index = (
    SELECT COUNT(*)
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'offline_order_keys'
      AND INDEX_NAME = 'uniq_offline_order_customer_key'
);
SET @pt_offline_order_key_sql = IF(
    @pt_add_offline_order_key_index = 0,
    'ALTER TABLE `offline_order_keys` ADD UNIQUE KEY `uniq_offline_order_customer_key` (`customer_id`, `idempotency_key`)',
    'SELECT 1'
);
PREPARE pt_offline_order_key_stmt FROM @pt_offline_order_key_sql;
EXECUTE pt_offline_order_key_stmt;
DEALLOCATE PREPARE pt_offline_order_key_stmt;
