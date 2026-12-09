-- ============================================================================
-- BagHub Module 7: Order Management Migration
-- Database: baghub_db
-- Safe non-destructive migration: extends existing orders table with full
-- status workflow and cancellation / COD payment collection audit fields.
-- ============================================================================

USE `baghub_db`;

-- ----------------------------------------------------------------------------
-- 1. Expand `orders.status` enum to include Confirmed and Processing
-- ----------------------------------------------------------------------------
ALTER TABLE `orders`
    MODIFY COLUMN `status` ENUM(
        'Pending',
        'Confirmed',
        'Processing',
        'Shipped',
        'Delivered',
        'Cancelled'
    ) NOT NULL DEFAULT 'Pending';

-- ----------------------------------------------------------------------------
-- 2. Add stock-restoration guard and cancellation / payment audit fields
-- ----------------------------------------------------------------------------
ALTER TABLE `orders`
    ADD COLUMN IF NOT EXISTS `stock_restored` TINYINT(1) NOT NULL DEFAULT 0 AFTER `payment_status`,
    ADD COLUMN IF NOT EXISTS `cancelled_at` TIMESTAMP NULL DEFAULT NULL AFTER `stock_restored`,
    ADD COLUMN IF NOT EXISTS `cancelled_by` INT UNSIGNED NULL DEFAULT NULL AFTER `cancelled_at`,
    ADD COLUMN IF NOT EXISTS `payment_collected_at` TIMESTAMP NULL DEFAULT NULL AFTER `cancelled_by`,
    ADD COLUMN IF NOT EXISTS `payment_collected_by` INT UNSIGNED NULL DEFAULT NULL AFTER `payment_collected_at`;

ALTER TABLE `orders`
    ADD KEY IF NOT EXISTS `idx_orders_cancelled_by` (`cancelled_by`),
    ADD KEY IF NOT EXISTS `idx_orders_payment_collected_by` (`payment_collected_by`),
    ADD CONSTRAINT `fk_orders_cancelled_by`
        FOREIGN KEY (`cancelled_by`) REFERENCES `users` (`id`)
        ON UPDATE CASCADE
        ON DELETE SET NULL,
    ADD CONSTRAINT `fk_orders_payment_collected_by`
        FOREIGN KEY (`payment_collected_by`) REFERENCES `users` (`id`)
        ON UPDATE CASCADE
        ON DELETE SET NULL;
