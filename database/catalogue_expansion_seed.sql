-- ============================================================================
-- BagHub Catalogue Expansion Seed Data (20 Additional Products)
-- Database: baghub_db
-- Run AFTER database/baghub.sql and the schema migrations.
-- Safe & repeatable: resolves category_id dynamically by category name and
-- inserts only missing products matched by exact name, never assuming IDs,
-- duplicating records, or overwriting existing product rows.
-- ============================================================================

SET NAMES utf8mb4;

USE `baghub_db`;

-- Backpacks (4 additional products -> 6 total)
INSERT INTO `products` (`category_id`, `name`, `description`, `price`, `discount`, `stock`, `image`, `is_featured`)
SELECT c.`id`, 'Alpine Roll-Top Urban Backpack', 'Weatherproof roll-top 26L commuter pack crafted from matte TPU-coated canvas with aluminum G-hook closure, side-zip laptop access, and ergonomic airflow back padding.', 3299.00, 10.00, 22, 'assets/images/products/alpine-rolltop-backpack.jpg', 1
FROM `categories` c
WHERE c.`name` = 'Backpacks'
  AND NOT EXISTS (SELECT 1 FROM `products` WHERE `name` = 'Alpine Roll-Top Urban Backpack')
LIMIT 1;

INSERT INTO `products` (`category_id`, `name`, `description`, `price`, `discount`, `stock`, `image`, `is_featured`)
SELECT c.`id`, 'Canvas & Leather Heritage Rucksack', 'Vintage-inspired heavy cotton canvas rucksack accented with full-grain cognac leather straps, brass buckle closures, and a roomy drawstring main compartment.', 3799.00, 15.00, 16, 'assets/images/products/canvas-heritage-rucksack.jpg', 0
FROM `categories` c
WHERE c.`name` = 'Backpacks'
  AND NOT EXISTS (SELECT 1 FROM `products` WHERE `name` = 'Canvas & Leather Heritage Rucksack')
LIMIT 1;

INSERT INTO `products` (`category_id`, `name`, `description`, `price`, `discount`, `stock`, `image`, `is_featured`)
SELECT c.`id`, 'AeroLite Foldable Daypack 20L', 'Ultra-light packable nylon daypack weighing just 240g that folds into its own zippered front pouch for effortless city excursions and carry-on backup storage.', 1599.00, 0.00, 45, 'assets/images/products/aerolite-foldable-daypack.jpg', 0
FROM `categories` c
WHERE c.`name` = 'Backpacks'
  AND NOT EXISTS (SELECT 1 FROM `products` WHERE `name` = 'AeroLite Foldable Daypack 20L')
LIMIT 1;

INSERT INTO `products` (`category_id`, `name`, `description`, `price`, `discount`, `stock`, `image`, `is_featured`)
SELECT c.`id`, 'Kodiak Waxed Canvas & Leather Backpack', 'Heavyweight charcoal woven canvas backpack finished with full-grain chestnut leather buckle straps, antique brass rivets, and a roomy weather-flap main compartment.', 3499.00, 10.00, 18, 'assets/images/products/kodiak-waxed-backpack.jpg', 0
FROM `categories` c
WHERE c.`name` = 'Backpacks'
  AND NOT EXISTS (SELECT 1 FROM `products` WHERE `name` = 'Kodiak Waxed Canvas & Leather Backpack')
LIMIT 1;

-- Handbags (4 additional products -> 6 total)
INSERT INTO `products` (`category_id`, `name`, `description`, `price`, `discount`, `stock`, `image`, `is_featured`)
SELECT c.`id`, 'Clara Pebbled Grey Leather Satchel', 'Structured pebbled dove-grey leather mini satchel accented with twin front buckle straps, gold-tone hardware, top grab handle, and detachable crossbody strap.', 3699.00, 10.00, 22, 'assets/images/products/clara-pebbled-satchel.jpg', 1
FROM `categories` c
WHERE c.`name` = 'Handbags'
  AND NOT EXISTS (SELECT 1 FROM `products` WHERE `name` = 'Clara Pebbled Grey Leather Satchel')
LIMIT 1;

INSERT INTO `products` (`category_id`, `name`, `description`, `price`, `discount`, `stock`, `image`, `is_featured`)
SELECT c.`id`, 'Noir Chevron Quilted Chain Bag', 'Supple matte-black chevron-quilted leather camera handbag styled with a top zip closure, antique brass chain strap, and lined interior slip pocket.', 4199.00, 15.00, 15, 'assets/images/products/noir-chevron-chain-bag.jpg', 1
FROM `categories` c
WHERE c.`name` = 'Handbags'
  AND NOT EXISTS (SELECT 1 FROM `products` WHERE `name` = 'Noir Chevron Quilted Chain Bag')
LIMIT 1;

INSERT INTO `products` (`category_id`, `name`, `description`, `price`, `discount`, `stock`, `image`, `is_featured`)
SELECT c.`id`, 'Amalfi Woven Leather Flap Handbag', 'Artisanal terracotta-orange woven body handbag topped with a smooth saddle leather fold-over flap, clasp lock, and structured top handle.', 3999.00, 0.00, 14, 'assets/images/products/amalfi-woven-handbag.jpg', 0
FROM `categories` c
WHERE c.`name` = 'Handbags'
  AND NOT EXISTS (SELECT 1 FROM `products` WHERE `name` = 'Amalfi Woven Leather Flap Handbag')
LIMIT 1;

INSERT INTO `products` (`category_id`, `name`, `description`, `price`, `discount`, `stock`, `image`, `is_featured`)
SELECT c.`id`, 'Blush Chevron Chain Shoulder Bag', 'Crisp pastel-blush structured flap shoulder bag featuring geometric chevron striping, polished silver-tone chain strap, and compact evening silhouette.', 2999.00, 12.00, 20, 'assets/images/products/blush-chevron-shoulder.jpg', 0
FROM `categories` c
WHERE c.`name` = 'Handbags'
  AND NOT EXISTS (SELECT 1 FROM `products` WHERE `name` = 'Blush Chevron Chain Shoulder Bag')
LIMIT 1;

-- Laptop Bags (4 additional products -> 6 total)
INSERT INTO `products` (`category_id`, `name`, `description`, `price`, `discount`, `stock`, `image`, `is_featured`)
SELECT c.`id`, 'Oxford Cognac Leather 15" Briefcase', 'Classic rich-mahogany full-grain leather laptop briefcase with twin front buckle pockets, reinforced top handle, and padded 15-inch notebook compartment.', 4599.00, 15.00, 16, 'assets/images/products/oxford-cognac-briefcase.jpg', 1
FROM `categories` c
WHERE c.`name` = 'Laptop Bags'
  AND NOT EXISTS (SELECT 1 FROM `products` WHERE `name` = 'Oxford Cognac Leather 15" Briefcase')
LIMIT 1;

INSERT INTO `products` (`category_id`, `name`, `description`, `price`, `discount`, `stock`, `image`, `is_featured`)
SELECT c.`id`, 'Minimalist Tan Leather 14" Laptop Sleeve', 'Ultra-slim saddle-tan leather portfolio sleeve tailored for 14-inch laptops and ultrabooks, featuring scratch-free suede lining and precision edge stitching.', 2199.00, 0.00, 34, 'assets/images/products/tan-leather-laptop-sleeve.jpg', 0
FROM `categories` c
WHERE c.`name` = 'Laptop Bags'
  AND NOT EXISTS (SELECT 1 FROM `products` WHERE `name` = 'Minimalist Tan Leather 14" Laptop Sleeve')
LIMIT 1;

INSERT INTO `products` (`category_id`, `name`, `description`, `price`, `discount`, `stock`, `image`, `is_featured`)
SELECT c.`id`, 'Stealth Black Leather Messenger 15"', 'Executive matte-black supple leather messenger bag equipped with a quick-release buckle flap, cushioned shoulder pad, and padded 15-inch laptop divider.', 3899.00, 10.00, 19, 'assets/images/products/stealth-black-messenger.jpg', 1
FROM `categories` c
WHERE c.`name` = 'Laptop Bags'
  AND NOT EXISTS (SELECT 1 FROM `products` WHERE `name` = 'Stealth Black Leather Messenger 15"')
LIMIT 1;

INSERT INTO `products` (`category_id`, `name`, `description`, `price`, `discount`, `stock`, `image`, `is_featured`)
SELECT c.`id`, 'Artisan Saddle Satchel 15.6" Laptop Bag', 'Handcrafted amber-tan distressed leather satchel featuring dual buckle straps, front accessory pocket, and spacious 15.6-inch work and document interior.', 4299.00, 8.00, 15, 'assets/images/products/artisan-saddle-satchel.jpg', 0
FROM `categories` c
WHERE c.`name` = 'Laptop Bags'
  AND NOT EXISTS (SELECT 1 FROM `products` WHERE `name` = 'Artisan Saddle Satchel 15.6" Laptop Bag')
LIMIT 1;

-- Travel Bags (4 additional products -> 6 total)
INSERT INTO `products` (`category_id`, `name`, `description`, `price`, `discount`, `stock`, `image`, `is_featured`)
SELECT c.`id`, 'Atlas Obsidian Hard-Shell Spinner Carry-On', 'Impact-resistant matte-obsidian polycarbonate cabin spinner suitcase with aluminum frame latches, silent 360-degree dual wheels, and multi-stage telescopic handle.', 6499.00, 10.00, 11, 'assets/images/products/atlas-obsidian-spinner.jpg', 1
FROM `categories` c
WHERE c.`name` = 'Travel Bags'
  AND NOT EXISTS (SELECT 1 FROM `products` WHERE `name` = 'Atlas Obsidian Hard-Shell Spinner Carry-On')
LIMIT 1;

INSERT INTO `products` (`category_id`, `name`, `description`, `price`, `discount`, `stock`, `image`, `is_featured`)
SELECT c.`id`, 'Mariner Navy 50L Wheeled Travel Duffel', 'Rugged deep-navy ballistic nylon rolling duffel bag featuring dual external compression buckles, reinforced haul handle, and wide-mouth packing bay.', 4799.00, 15.00, 17, 'assets/images/products/mariner-navy-duffel.jpg', 0
FROM `categories` c
WHERE c.`name` = 'Travel Bags'
  AND NOT EXISTS (SELECT 1 FROM `products` WHERE `name` = 'Mariner Navy 50L Wheeled Travel Duffel')
LIMIT 1;

INSERT INTO `products` (`category_id`, `name`, `description`, `price`, `discount`, `stock`, `image`, `is_featured`)
SELECT c.`id`, 'Jetsetter 2-Piece Navy Travel Duffel Set', 'Coordinated navy travel duffel and matching padded tech organizer pouch built with water-repellent twill fabric, leather-accented grab handle, and dual side zips.', 5199.00, 12.00, 14, 'assets/images/products/jetsetter-duffel-set.jpg', 0
FROM `categories` c
WHERE c.`name` = 'Travel Bags'
  AND NOT EXISTS (SELECT 1 FROM `products` WHERE `name` = 'Jetsetter 2-Piece Navy Travel Duffel Set')
LIMIT 1;

INSERT INTO `products` (`category_id`, `name`, `description`, `price`, `discount`, `stock`, `image`, `is_featured`)
SELECT c.`id`, 'Outlander Khaki Canvas Weekender Holdall', 'Heritage khaki waxed cotton travel holdall reinforced with espresso leather belly straps and rolled carry handles for effortless road trips and overnight escapes.', 4199.00, 0.00, 18, 'assets/images/products/outlander-khaki-holdall.jpg', 1
FROM `categories` c
WHERE c.`name` = 'Travel Bags'
  AND NOT EXISTS (SELECT 1 FROM `products` WHERE `name` = 'Outlander Khaki Canvas Weekender Holdall')
LIMIT 1;

-- Wallets (4 additional products -> 6 total)
INSERT INTO `products` (`category_id`, `name`, `description`, `price`, `discount`, `stock`, `image`, `is_featured`)
SELECT c.`id`, 'Artisan Mahogany Stitched Bifold Wallet', 'Hand-burnished mahogany full-grain leather bifold wallet featuring heavy waxed-thread perimeter stitching, 6 angled card slots, and full-length note sleeve.', 1499.00, 0.00, 42, 'assets/images/products/artisan-mahogany-bifold.jpg', 1
FROM `categories` c
WHERE c.`name` = 'Wallets'
  AND NOT EXISTS (SELECT 1 FROM `products` WHERE `name` = 'Artisan Mahogany Stitched Bifold Wallet')
LIMIT 1;

INSERT INTO `products` (`category_id`, `name`, `description`, `price`, `discount`, `stock`, `image`, `is_featured`)
SELECT c.`id`, 'Executive Pebbled Black Card Sleeve', 'Ultra-thin pebbled black calfskin front-pocket cardholder with 4 quick-draw exterior slots and a central folded-bill compartment for minimalist carry.', 999.00, 10.00, 55, 'assets/images/products/executive-pebbled-card-sleeve.jpg', 0
FROM `categories` c
WHERE c.`name` = 'Wallets'
  AND NOT EXISTS (SELECT 1 FROM `products` WHERE `name` = 'Executive Pebbled Black Card Sleeve')
LIMIT 1;

INSERT INTO `products` (`category_id`, `name`, `description`, `price`, `discount`, `stock`, `image`, `is_featured`)
SELECT c.`id`, 'Urban Slate Pull-Tab Slim Wallet', 'Compact matte-black grain leather wallet engineered with an elastic quick-access card pocket, interior ID window, and slim RFID-blocking profile.', 1399.00, 5.00, 38, 'assets/images/products/urban-slate-slim-wallet.jpg', 0
FROM `categories` c
WHERE c.`name` = 'Wallets'
  AND NOT EXISTS (SELECT 1 FROM `products` WHERE `name` = 'Urban Slate Pull-Tab Slim Wallet')
LIMIT 1;

INSERT INTO `products` (`category_id`, `name`, `description`, `price`, `discount`, `stock`, `image`, `is_featured`)
SELECT c.`id`, 'Monogram Pebbled Zip Coin & Card Wallet', 'Compact black textured leather zip-top wallet combining exterior card slots with a secure metal-zipper coin and folded-currency pocket.', 1599.00, 15.00, 30, 'assets/images/products/monogram-zip-card-wallet.jpg', 0
FROM `categories` c
WHERE c.`name` = 'Wallets'
  AND NOT EXISTS (SELECT 1 FROM `products` WHERE `name` = 'Monogram Pebbled Zip Coin & Card Wallet')
LIMIT 1;
