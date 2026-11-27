-- Run once on an existing 2PTrade database to enable the PWA + Web Push
-- features. Fresh installs can import database/schema.sql instead.
-- Safe to run more than once.

ALTER TABLE `orders`
  MODIFY COLUMN `status`
  ENUM('Pending','Confirmed','Processing','Ready','Completed','Cancelled')
  NOT NULL DEFAULT 'Pending';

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
