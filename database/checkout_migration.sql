-- ============================================================================
-- BagHub Module 6: Checkout & Order Placement Migration
-- Database: baghub_db
-- Safe non-destructive migration: alters existing orders & order_items tables
-- without dropping or recreating any tables or modifying existing records.
-- ============================================================================

USE `baghub_db`;

-- ----------------------------------------------------------------------------
-- 1. Extend existing `orders` table with delivery & payment columns
-- ----------------------------------------------------------------------------
ALTER TABLE `orders`
    ADD COLUMN IF NOT EXISTS `email` VARCHAR(191) NOT NULL AFTER `phone`,
    ADD COLUMN IF NOT EXISTS `city` VARCHAR(100) NOT NULL AFTER `address`,
    ADD COLUMN IF NOT EXISTS `state` VARCHAR(100) NOT NULL AFTER `city`,
    ADD COLUMN IF NOT EXISTS `payment_method` ENUM('COD', 'UPI', 'CARD', 'NETBANKING') NOT NULL DEFAULT 'COD' AFTER `status`,
    ADD COLUMN IF NOT EXISTS `payment_status` ENUM('Pending', 'Paid', 'Failed') NOT NULL DEFAULT 'Pending' AFTER `payment_method`,
    ADD COLUMN IF NOT EXISTS `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER `created_at`;

ALTER TABLE `orders`
    ADD INDEX IF NOT EXISTS `idx_orders_payment_method` (`payment_method`),
    ADD INDEX IF NOT EXISTS `idx_orders_payment_status` (`payment_status`);

-- ----------------------------------------------------------------------------
-- 2. Extend existing `order_items` table with snapshots & safe FK deletion
-- ----------------------------------------------------------------------------
ALTER TABLE `order_items`
    DROP FOREIGN KEY `fk_order_items_product`;

ALTER TABLE `order_items`
    MODIFY COLUMN `product_id` INT UNSIGNED NULL,
    ADD COLUMN IF NOT EXISTS `product_name` VARCHAR(180) NOT NULL AFTER `product_id`,
    ADD COLUMN IF NOT EXISTS `line_total` DECIMAL(10, 2) NOT NULL AFTER `price`,
    ADD COLUMN IF NOT EXISTS `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP AFTER `line_total`;

ALTER TABLE `order_items`
    ADD CONSTRAINT `fk_order_items_product`
        FOREIGN KEY (`product_id`) REFERENCES `products` (`id`)
        ON UPDATE CASCADE
        ON DELETE SET NULL,
    ADD CONSTRAINT `chk_order_items_line_total` CHECK (`line_total` >= 0);
