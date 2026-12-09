-- ============================================================================
-- BagHub E-Commerce Database Schema & Seed Data
-- Database: baghub_db
-- Engine: InnoDB | Charset: utf8mb4
-- ============================================================================

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET time_zone = "+00:00";
SET NAMES utf8mb4;

CREATE DATABASE IF NOT EXISTS `baghub_db`
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE `baghub_db`;

-- ----------------------------------------------------------------------------
-- 1. Users Table
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `users` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(120) NOT NULL,
    `email` VARCHAR(191) NOT NULL,
    `password` VARCHAR(255) NOT NULL,
    `role` ENUM('customer', 'admin') NOT NULL DEFAULT 'customer',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_users_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. Categories Table
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `categories` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name` VARCHAR(100) NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_categories_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. Products Table
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `products` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `category_id` INT UNSIGNED NOT NULL,
    `name` VARCHAR(180) NOT NULL,
    `description` TEXT NOT NULL,
    `price` DECIMAL(10, 2) NOT NULL,
    `discount` DECIMAL(5, 2) NOT NULL DEFAULT 0.00 COMMENT 'Discount percentage (0.00 - 100.00)',
    `stock` INT UNSIGNED NOT NULL DEFAULT 0,
    `image` VARCHAR(255) NOT NULL,
    `is_featured` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_products_category_id` (`category_id`),
    KEY `idx_products_is_featured` (`is_featured`),
    CONSTRAINT `fk_products_category`
        FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT `chk_products_price` CHECK (`price` >= 0),
    CONSTRAINT `chk_products_discount` CHECK (`discount` >= 0 AND `discount` <= 100)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. Wishlist Table
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `wishlist` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` INT UNSIGNED NOT NULL,
    `product_id` INT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_wishlist_user_product` (`user_id`, `product_id`),
    KEY `idx_wishlist_product_id` (`product_id`),
    CONSTRAINT `fk_wishlist_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT `fk_wishlist_product`
        FOREIGN KEY (`product_id`) REFERENCES `products` (`id`)
        ON UPDATE CASCADE
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. Orders Table
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `orders` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id` INT UNSIGNED NOT NULL,
    `total` DECIMAL(10, 2) NOT NULL,
    `status` ENUM('Pending', 'Shipped', 'Delivered', 'Cancelled') NOT NULL DEFAULT 'Pending',
    `name` VARCHAR(120) NOT NULL,
    `phone` VARCHAR(20) NOT NULL,
    `address` TEXT NOT NULL,
    `pincode` VARCHAR(12) NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_orders_user_id` (`user_id`),
    KEY `idx_orders_status` (`status`),
    CONSTRAINT `fk_orders_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT `chk_orders_total` CHECK (`total` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. Order Items Table
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `order_items` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `order_id` INT UNSIGNED NOT NULL,
    `product_id` INT UNSIGNED NOT NULL,
    `qty` INT UNSIGNED NOT NULL,
    `price` DECIMAL(10, 2) NOT NULL COMMENT 'Unit price at the time of purchase',
    PRIMARY KEY (`id`),
    KEY `idx_order_items_order_id` (`order_id`),
    KEY `idx_order_items_product_id` (`product_id`),
    CONSTRAINT `fk_order_items_order`
        FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`)
        ON UPDATE CASCADE
        ON DELETE CASCADE,
    CONSTRAINT `fk_order_items_product`
        FOREIGN KEY (`product_id`) REFERENCES `products` (`id`)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    CONSTRAINT `chk_order_items_qty` CHECK (`qty` > 0),
    CONSTRAINT `chk_order_items_price` CHECK (`price` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- Seed Data: 5 Categories
-- ----------------------------------------------------------------------------
INSERT INTO `categories` (`id`, `name`) VALUES
    (1, 'Backpacks'),
    (2, 'Handbags'),
    (3, 'Laptop Bags'),
    (4, 'Travel Bags'),
    (5, 'Wallets');

-- ----------------------------------------------------------------------------
-- Seed Data: 10 Sample Bag Products
-- ----------------------------------------------------------------------------
INSERT INTO `products` (`category_id`, `name`, `description`, `price`, `discount`, `stock`, `image`, `is_featured`) VALUES
    (
        1,
        'Nordic Ridge Commuter Backpack',
        'Water-resistant 24L daily backpack crafted from recycled ballistic nylon with padded shoulder straps, a hidden anti-theft rear pocket, and dual side bottle sleeves.',
        2999.00,
        15.00,
        35,
        'assets/images/products/nordic-ridge-backpack.jpg',
        1
    ),
    (
        1,
        'Summit Trail Daypack 30L',
        'Lightweight ripstop daypack engineered for weekend hikes and city errands, featuring a breathable mesh back panel, sternum strap, and quick-access top organizer.',
        2499.00,
        10.00,
        28,
        'assets/images/products/summit-trail-daypack.jpg',
        0
    ),
    (
        2,
        'Sienna Structured Leather Tote',
        'Minimalist full-grain vegan leather handbag with reinforced top handles, magnetic snap closure, detachable crossbody strap, and interior zip compartment.',
        3499.00,
        20.00,
        20,
        'assets/images/products/sienna-structured-tote.jpg',
        1
    ),
    (
        2,
        'Evelyn Quilted Crossbody Bag',
        'Compact diamond-quilted shoulder handbag finished with brushed gold hardware, turn-lock flap, and dual interior slip pockets for effortless evening styling.',
        2799.00,
        0.00,
        24,
        'assets/images/products/evelyn-quilted-crossbody.jpg',
        1
    ),
    (
        3,
        'Apex Slim 15.6" Laptop Briefcase',
        'Tailored water-repellent work briefcase featuring a 360-degree shock-absorbing 15.6-inch laptop sleeve, trolley pass-through strap, and cable organizer.',
        3199.00,
        12.00,
        30,
        'assets/images/products/apex-slim-briefcase.jpg',
        1
    ),
    (
        3,
        'Metro Tech Messenger 16"',
        'Modern urban messenger bag with dedicated padded compartments for a 16-inch laptop and tablet, magnetic buckle closure, and quick-release padded strap.',
        2899.00,
        5.00,
        18,
        'assets/images/products/metro-tech-messenger.jpg',
        0
    ),
    (
        4,
        'Voyager 45L Weekender Duffel',
        'Carry-on compliant travel duffel built from waxed canvas and leather trim, complete with a ventilated shoe pocket, wide main opening, and detachable shoulder strap.',
        4499.00,
        18.00,
        15,
        'assets/images/products/voyager-weekender-duffel.jpg',
        1
    ),
    (
        4,
        'Horizon Expandable Cabin Carry-On',
        'Soft-shell cabin travel bag with expandable gusset, lockable heavy-duty zippers, compression straps, and rugged corner guards for stress-free flights.',
        4999.00,
        10.00,
        12,
        'assets/images/products/horizon-cabin-carryon.jpg',
        0
    ),
    (
        5,
        'Heritage RFID Bifold Leather Wallet',
        'Hand-stitched genuine leather bifold wallet equipped with RFID-blocking lining, 8 card slots, full-length currency divider, and slim pocket profile.',
        1299.00,
        0.00,
        50,
        'assets/images/products/heritage-rfid-bifold.jpg',
        0
    ),
    (
        5,
        'Vanguard Zip-Around Travel Wallet',
        'All-in-one zippered organizer wallet with passport sleeve, 10 card slots, coin zip pocket, and sim/pin holder crafted in pebbled matte leather.',
        1699.00,
        15.00,
        40,
        'assets/images/products/vanguard-zip-wallet.jpg',
        1
    );
