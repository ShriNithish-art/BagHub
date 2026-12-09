# BagHub — Modern Bag E-Commerce Platform

BagHub is a full-featured, responsive bag e-commerce web application built with **plain PHP**, **MySQL (PDO)**, **Tailwind CSS (CDN)**, and **Montserrat** typography, with cleanly separated customer and administrator interfaces.

**Localhost URL:** `http://localhost/baghub/`

---

## Features

### Customer Storefront (`baghub/`)
- **Homepage (`index.php`):** Storefront landing page displaying live database health, category collections (`Backpacks`, `Handbags`, `Laptop Bags`, `Travel Bags`, `Wallets`), and shop links.
- **Shop Catalogue (`shop.php`):** Dynamic product grid with category filtering, keyword search, and price/newest sorting.
- **Product Details (`product.php`):** Product gallery image, category badge, pricing with discount calculation, stock indicator, quantity selector bounded by available stock, and related products from the same category.
- **Authentication (`register.php`, `login.php`, `logout.php`):** Secure registration, login, and logout with session regeneration and server-enforced customer role assignment.
- **Persistent Shopping Cart (`cart.php`):** Database-backed per-user cart with quantity updates, item removal, stock availability checks, server-side subtotal calculation, and live navbar cart count.
- **Checkout & Order Confirmation (`checkout.php`, `order_success.php`):** Delivery address form with Indian phone and postal code validation, transactional stock locking (`SELECT ... FOR UPDATE`), single-use idempotency protection, order-time item snapshots, and confirmation summary.
- **Customer Orders (`my_orders.php`, `order_details.php`):** Order history, detailed purchase snapshots, status tracking timeline, and self-service cancellation for eligible (`Pending` / `Confirmed`) orders with single-pass stock restoration.

### Admin Panel (`baghub/admin/`)
- **Admin Dashboard (`admin/index.php`):** Live KPI overview covering customers, products, categories, orders by status, low-stock alerts, recent orders, and separate **Collected COD** vs. **Pending COD** totals.
- **Product Management (`admin/products.php`):** Searchable/filterable product list, create/edit/delete workflows, image MIME/size validation (`JPG`, `PNG`, `WEBP` up to 3 MB), and safe product deletion without breaking historical order snapshots.
- **Category Management (`admin/categories.php`):** Create and rename categories, plus safe deletion that blocks removal of non-empty categories unless products are explicitly reassigned.
- **Customer Management (`admin/customers.php`):** Searchable customer directory showing registration dates and order counts without exposing password hashes or tokens.
- **Order & Payment Management (`admin/orders.php`, `admin/order_details.php`, `admin/update_order_status.php`):** Search/filter all orders, enforce forward order status transitions, restore stock once upon admin cancellation, and record Cash on Delivery (COD) payment collection (`Pending` to `Paid`) independently from delivery status.

---

## Current Payment Support

- **Cash on Delivery (COD):** Fully enabled and active for checkout and admin payment collection tracking.
- **Online Payment Methods (`UPI`, `Credit/Debit Cards`, `Net Banking`):** Displayed as **Coming Soon** and disabled on both client and server sides; forged online payment submissions are rejected.

---

## Security Features

- **PDO Prepared Statements:** Parameterized queries (`ATTR_EMULATE_PREPARES => false`) across all customer and admin database operations.
- **CSRF Protection:** Per-session tokens validated via `hash_equals()` on all state-changing POST forms.
- **Password Security:** `password_hash()` (`PASSWORD_DEFAULT`) and `password_verify()` with automatic `password_needs_rehash()`.
- **Role-Based Access Control (RBAC):** Dedicated `requireLogin()` and `requireAdmin()` guards backed by server-side session state; registration always assigns `'customer'`.
- **Session Hardening:** `HttpOnly` + `SameSite=Lax` cookies, session ID regeneration on login, and full session/cookie cleanup on logout.
- **Ownership & Integrity Enforcement:** Customer cart and order queries filter strictly by authenticated `user_id`; checkout uses database transactions, row-level locking, and server-side price/stock calculation.
- **XSS Output Escaping:** Centralized `e()` escaping helper applied to rendered database and user inputs.
- **Safe File Handling:** Strict upload MIME/dimension checks (`finfo` + `getimagesize`), random generated filenames, path-traversal guards in `resolveProductImage()`, and `.htaccess` rules blocking directory indexing and direct access to `.sql`, `.env`, `.log`, `.ini`, and `.bak` files.

---

## Technologies Used

- **Backend:** Plain PHP 8+ (strict types, no frameworks)
- **Database:** MySQL / MariaDB via PDO
- **Frontend Styling:** Tailwind CSS (CDN) & Montserrat font (Google Fonts)
- **Server Environment:** Apache (XAMPP)

---

## Project Folder Structure

```text
baghub/
├── admin/
│   ├── assets/
│   │   ├── css/
│   │   ├── images/
│   │   └── js/
│   ├── includes/
│   │   ├── admin_functions.php
│   │   └── admin_sidebar.php
│   ├── categories.php
│   ├── customers.php
│   ├── index.php
│   ├── order_details.php
│   ├── orders.php
│   ├── products.php
│   └── update_order_status.php
├── assets/
│   ├── css/
│   ├── images/
│   │   ├── banners/
│   │   └── products/          # Seeded product images + SOURCES_AND_LICENSES.txt
│   └── js/
├── config/
│   ├── database.example.php   # Template database configuration (copy to database.php)
│   └── database.php           # Local database config (ignored by Git)
├── database/
│   ├── baghub.sql
│   ├── cart_migration.sql
│   ├── catalogue_expansion_seed.sql
│   ├── checkout_migration.sql
│   └── order_management_migration.sql
├── includes/
│   ├── cart_functions.php
│   ├── checkout_functions.php
│   ├── footer.php
│   ├── functions.php
│   ├── navbar.php
│   └── order_functions.php
├── uploads/
│   └── products/
├── .gitignore
├── .htaccess
├── cart.php
├── checkout.php
├── index.php
├── login.php
├── logout.php
├── my_orders.php
├── order_details.php
├── order_success.php
├── product.php
├── README.md
├── register.php
└── shop.php
```

---

## XAMPP Installation & Database Setup

1. **Place Project in XAMPP:**
   Clone or extract this repository into `C:\xampp\htdocs\baghub`.
2. **Start Services:**
   Open the **XAMPP Control Panel** and start **Apache** and **MySQL**.
3. **Create Database & Import SQL Files (in order):**
   Open **phpMyAdmin** (`http://localhost/phpmyadmin`), create database `baghub_db` (or let `baghub.sql` create it), select `baghub_db`, and import the SQL files in the following sequence:
   1. `database/baghub.sql` (base schema, 5 categories, and first 10 products)
   2. `database/cart_migration.sql` (persistent carts and cart items tables)
   3. `database/checkout_migration.sql` (order and order item snapshots schema updates)
   4. `database/order_management_migration.sql` (cancellation, stock restoration, and COD collection columns)
   5. `database/catalogue_expansion_seed.sql` (idempotent seed adding the remaining 20 products for a full 30-product catalogue matching `assets/images/products/`)
4. **Configure Database Connection:**
   Copy `config/database.example.php` to `config/database.php` and set your MySQL connection constants:
   ```php
   define('DB_HOST', '127.0.0.1');
   define('DB_NAME', 'baghub_db');
   define('DB_USER', 'your_mysql_user');
   define('DB_PASS', 'your_mysql_password');
   ```
5. **Open the Application:**
   Visit `http://localhost/baghub/` in your browser.

---

## Admin Setup Instructions

Self-registration (`register.php`) always creates accounts with the `customer` role and never allows selecting admin privileges. To provision an administrator account safely in your local database:

1. Register an account normally through `http://localhost/baghub/register.php` with your chosen strong password (hashed automatically via `password_hash()`).
2. In **phpMyAdmin** (`baghub_db` -> `users`), promote that specific account using SQL:
   ```sql
   UPDATE users SET role = 'admin' WHERE email = 'your-admin-email@example.com' LIMIT 1;
   ```
3. Log out and sign back in via `http://localhost/baghub/login.php` so the updated role is loaded into your session, then access `http://localhost/baghub/admin/index.php`.
