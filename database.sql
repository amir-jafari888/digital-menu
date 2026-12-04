-- ============================================================================
--  منوچی (Monochi) — Digital Menu, Loyalty & In-app Ads
--  MySQL / MariaDB schema + demo data
--
--  Import:  phpMyAdmin > Import > choose this file (UTF-8)
--  The script creates the `digital_menu` database if it does not exist.
--  Safe to re-run: tables are dropped and recreated (DATA IS LOST).
--
--  Conventions
--    * Engine InnoDB, charset utf8mb4 / utf8mb4_unicode_ci
--    * Money is stored as an integer number of Toman (no decimals)
--    * Timestamps are DATETIME in Asia/Tehran local time
--    * Soft state is expressed with ENUM status columns
-- ============================================================================

SET NAMES utf8mb4;
SET time_zone = '+03:30';
SET FOREIGN_KEY_CHECKS = 0;
SET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO,STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION';

CREATE DATABASE IF NOT EXISTS `digital_menu`
    DEFAULT CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE `digital_menu`;

-- Drop in reverse dependency order so a re-import always starts clean.
-- Drop phase-one platform tables before their dependencies.
DROP TABLE IF EXISTS `service_work_orders`;
DROP TABLE IF EXISTS `event_bookings`;
DROP TABLE IF EXISTS `photography_projects`;
DROP TABLE IF EXISTS `cleaning_requests`;
DROP TABLE IF EXISTS `laundry_orders`;
DROP TABLE IF EXISTS `florist_orders`;
DROP TABLE IF EXISTS `bakery_custom_orders`;
DROP TABLE IF EXISTS `veterinary_appointments`;
DROP TABLE IF EXISTS `clinic_appointments`;
DROP TABLE IF EXISTS `petshop_catalog_items`;
DROP TABLE IF EXISTS `car_wash_queue`;
DROP TABLE IF EXISTS `auto_repair_work_orders`;
DROP TABLE IF EXISTS `hotel_reservations`;
DROP TABLE IF EXISTS `travel_bookings`;
DROP TABLE IF EXISTS `real_estate_listings`;
DROP TABLE IF EXISTS `apparel_variants`;
DROP TABLE IF EXISTS `gym_memberships`;
DROP TABLE IF EXISTS `schema_migrations`;
DROP TABLE IF EXISTS `tenant_module_settings`;
DROP TABLE IF EXISTS `module_capabilities`;
DROP TABLE IF EXISTS `industry_capabilities`;
DROP TABLE IF EXISTS `industry_modules`;
DROP TABLE IF EXISTS `module_entitlements`;
DROP TABLE IF EXISTS `module_permissions`;
DROP TABLE IF EXISTS `module_dependencies`;
DROP TABLE IF EXISTS `module_versions`;
DROP TABLE IF EXISTS `subscription_entitlement_snapshots`;
DROP TABLE IF EXISTS `subscription_history`;
DROP TABLE IF EXISTS `subscription_entitlements`;
DROP TABLE IF EXISTS `plan_entitlements`;
DROP TABLE IF EXISTS `audit_events`;
DROP TABLE IF EXISTS `membership_branch_scopes`;
DROP TABLE IF EXISTS `membership_roles`;
DROP TABLE IF EXISTS `role_permissions`;
DROP TABLE IF EXISTS `tenant_memberships`;
DROP TABLE IF EXISTS `branches`;
DROP TABLE IF EXISTS `product_modules`;
DROP TABLE IF EXISTS `modules`;
DROP TABLE IF EXISTS `roles`;
DROP TABLE IF EXISTS `permissions`;
DROP TABLE IF EXISTS `features`;
DROP TABLE IF EXISTS `plans`;
DROP TABLE IF EXISTS `saas_products`;
DROP TABLE IF EXISTS `industries`;
DROP TABLE IF EXISTS `uploaded_files`;
DROP TABLE IF EXISTS `audit_logs`;
DROP TABLE IF EXISTS `settings`;
DROP TABLE IF EXISTS `payments`;
DROP TABLE IF EXISTS `subscriptions`;
DROP TABLE IF EXISTS `contact_messages`;
DROP TABLE IF EXISTS `ad_events`;
DROP TABLE IF EXISTS `ad_campaigns`;
DROP TABLE IF EXISTS `reward_redemptions`;
DROP TABLE IF EXISTS `rewards`;
DROP TABLE IF EXISTS `loyalty_transactions`;
DROP TABLE IF EXISTS `order_items`;
DROP TABLE IF EXISTS `orders`;
DROP TABLE IF EXISTS `customers`;
DROP TABLE IF EXISTS `dining_tables`;
DROP TABLE IF EXISTS `products`;
DROP TABLE IF EXISTS `categories`;
DROP TABLE IF EXISTS `menus`;
DROP TABLE IF EXISTS `login_attempts`;
DROP TABLE IF EXISTS `rate_limits`;
DROP TABLE IF EXISTS `users`;
DROP TABLE IF EXISTS `tenants`;
DROP TABLE IF EXISTS `plans`;

-- ----------------------------------------------------------------------------
--  Plans
-- ----------------------------------------------------------------------------
CREATE TABLE `plans` (
    `id`            TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `product_id`    INT UNSIGNED NULL,
    `slug`          VARCHAR(40)  NOT NULL,
    `name`          VARCHAR(80)  NOT NULL,
    `description`   VARCHAR(255) NOT NULL DEFAULT '',
    `monthly_price` INT UNSIGNED NOT NULL DEFAULT 0,
    `yearly_price`  INT UNSIGNED NOT NULL DEFAULT 0,
    `features`      JSON NULL,
    `status`        ENUM('development','testing','published','disabled') NOT NULL DEFAULT 'development',
    `version`       INT UNSIGNED NOT NULL DEFAULT 1,
    `sort_order`    TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `is_active`     TINYINT(1)   NOT NULL DEFAULT 1,
    `created_at`    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_plans_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
--  Tenants (businesses / cafes / restaurants)
-- ----------------------------------------------------------------------------
CREATE TABLE `tenants` (
    `id`            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name`          VARCHAR(120) NOT NULL,
    `slug`          VARCHAR(60)  NOT NULL,
    `category`      ENUM('cafe','restaurant','bakery','dessert','other') NOT NULL DEFAULT 'cafe',
    `industry_id`   INT UNSIGNED NULL,
    `description`   VARCHAR(500) NOT NULL DEFAULT '',
    `phone`         VARCHAR(20)  NULL,
    `address`       VARCHAR(255) NOT NULL DEFAULT '',
    `logo`          VARCHAR(255) NULL,
    `cover`         VARCHAR(255) NULL,
    `status`        ENUM('pending','active','suspended') NOT NULL DEFAULT 'pending',
    `plan_id`       TINYINT UNSIGNED NULL,
    `trial_ends_at` DATETIME NULL,
    `created_at`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_tenants_slug` (`slug`),
    KEY `idx_tenants_status` (`status`),
    KEY `fk_tenants_plan` (`plan_id`),
    CONSTRAINT `fk_tenants_plan` FOREIGN KEY (`plan_id`) REFERENCES `plans` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
--  Users (platform admins, business owners, staff)
-- ----------------------------------------------------------------------------
CREATE TABLE `users` (
    `id`                   INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `tenant_id`            INT UNSIGNED NULL,
    `name`                 VARCHAR(120) NOT NULL,
    `email`                VARCHAR(190) NULL,
    `phone`                VARCHAR(20)  NULL,
    `password_hash`        VARCHAR(255) NOT NULL,
    `role`                 ENUM('super_admin','owner','staff') NOT NULL DEFAULT 'owner',
    `status`               ENUM('active','disabled') NOT NULL DEFAULT 'active',
    `must_change_password` TINYINT(1) NOT NULL DEFAULT 0,
    `email_verified_at`    DATETIME NULL,
    `last_login_at`        DATETIME NULL,
    `last_login_ip_hash`   CHAR(64) NULL,
    `created_at`           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_users_email` (`email`),
    UNIQUE KEY `uq_users_phone` (`phone`),
    KEY `idx_users_tenant_role` (`tenant_id`, `role`),
    KEY `idx_users_status` (`status`),
    CONSTRAINT `fk_users_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
--  Rate limiting (fixed window + temporary block), used for login,
--  registration, contact, order creation and the whole API.
-- ----------------------------------------------------------------------------
CREATE TABLE `rate_limits` (
    `bucket`        VARCHAR(190) NOT NULL,
    `hits`          SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    `window_start`  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `blocked_until` DATETIME NULL,
    `updated_at`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`bucket`),
    KEY `idx_rate_limits_blocked` (`blocked_until`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
--  Login attempts (forensics + per-identifier lockout)
-- ----------------------------------------------------------------------------
CREATE TABLE `login_attempts` (
    `id`             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `identifier_hash` CHAR(64) NOT NULL,
    `ip_hash`         CHAR(64) NOT NULL,
    `success`         TINYINT(1) NOT NULL DEFAULT 0,
    `created_at`      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_attempts_identifier` (`identifier_hash`, `created_at`),
    KEY `idx_attempts_ip` (`ip_hash`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
--  Menus / categories / products
-- ----------------------------------------------------------------------------
CREATE TABLE `menus` (
    `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `tenant_id`    INT UNSIGNED NOT NULL,
    `name`         VARCHAR(100) NOT NULL,
    `is_default`   TINYINT(1) NOT NULL DEFAULT 0,
    `is_published` TINYINT(1) NOT NULL DEFAULT 0,
    `qr_token`     CHAR(32) NOT NULL,
    `created_at`   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_menus_qr` (`qr_token`),
    KEY `idx_menus_tenant` (`tenant_id`, `is_default`),
    CONSTRAINT `fk_menus_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `categories` (
    `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `tenant_id`   INT UNSIGNED NOT NULL,
    `menu_id`     INT UNSIGNED NOT NULL,
    `name`        VARCHAR(100) NOT NULL,
    `description` VARCHAR(255) NOT NULL DEFAULT '',
    `sort_order`  SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    `is_active`   TINYINT(1) NOT NULL DEFAULT 1,
    `created_at`  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_categories_menu` (`menu_id`, `sort_order`),
    KEY `idx_categories_tenant` (`tenant_id`),
    CONSTRAINT `fk_categories_menu` FOREIGN KEY (`menu_id`) REFERENCES `menus` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_categories_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `products` (
    `id`               INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `tenant_id`        INT UNSIGNED NOT NULL,
    `category_id`      INT UNSIGNED NULL,
    `name`             VARCHAR(160) NOT NULL,
    `description`      TEXT NULL,
    `price`            INT UNSIGNED NOT NULL DEFAULT 0,
    `compare_at_price` INT UNSIGNED NULL,
    `image`            VARCHAR(255) NULL,
    `is_available`     TINYINT(1) NOT NULL DEFAULT 1,
    `is_featured`      TINYINT(1) NOT NULL DEFAULT 0,
    `calories`         SMALLINT UNSIGNED NULL,
    `allergens`        VARCHAR(255) NOT NULL DEFAULT '',
    `sort_order`       SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    `created_at`       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_products_tenant` (`tenant_id`, `is_available`),
    KEY `idx_products_category` (`category_id`, `sort_order`),
    CONSTRAINT `fk_products_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_products_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `dining_tables` (
    `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `tenant_id`  INT UNSIGNED NOT NULL,
    `label`      VARCHAR(40) NOT NULL,
    `qr_token`   CHAR(32) NOT NULL,
    `is_active`  TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_tables_qr` (`qr_token`),
    UNIQUE KEY `uq_tables_label` (`tenant_id`, `label`),
    CONSTRAINT `fk_tables_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
--  Customers & loyalty
-- ----------------------------------------------------------------------------
CREATE TABLE `customers` (
    `id`             BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `tenant_id`      INT UNSIGNED NOT NULL,
    `phone`          VARCHAR(20) NOT NULL,
    `name`           VARCHAR(120) NOT NULL DEFAULT '',
    `email`          VARCHAR(190) NULL,
    `birthday`       DATE NULL,
    `points_balance` INT UNSIGNED NOT NULL DEFAULT 0,
    `total_spent`    BIGINT UNSIGNED NOT NULL DEFAULT 0,
    `visits`         INT UNSIGNED NOT NULL DEFAULT 0,
    `last_visit_at`  DATETIME NULL,
    `created_at`     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_customers_phone` (`tenant_id`, `phone`),
    KEY `idx_customers_tenant_points` (`tenant_id`, `points_balance`),
    CONSTRAINT `fk_customers_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `orders` (
    `id`            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `tenant_id`     INT UNSIGNED NOT NULL,
    `menu_id`       INT UNSIGNED NULL,
    `table_id`      INT UNSIGNED NULL,
    `customer_id`   BIGINT UNSIGNED NULL,
    `code`          VARCHAR(20) NOT NULL,
    `type`          ENUM('dine_in','takeaway','delivery') NOT NULL DEFAULT 'dine_in',
    `status`        ENUM('pending','confirmed','preparing','ready','completed','canceled') NOT NULL DEFAULT 'pending',
    `subtotal`      INT UNSIGNED NOT NULL DEFAULT 0,
    `discount`      INT UNSIGNED NOT NULL DEFAULT 0,
    `total`         INT UNSIGNED NOT NULL DEFAULT 0,
    `points_earned` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    `note`          VARCHAR(500) NOT NULL DEFAULT '',
    `placed_at`     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `completed_at`  DATETIME NULL,
    `created_at`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_orders_code` (`code`),
    KEY `idx_orders_tenant_status` (`tenant_id`, `status`, `placed_at`),
    KEY `idx_orders_customer` (`customer_id`),
    CONSTRAINT `fk_orders_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_orders_menu` FOREIGN KEY (`menu_id`) REFERENCES `menus` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_orders_table` FOREIGN KEY (`table_id`) REFERENCES `dining_tables` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_orders_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `order_items` (
    `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `order_id`   BIGINT UNSIGNED NOT NULL,
    `product_id` INT UNSIGNED NULL,
    `name`       VARCHAR(160) NOT NULL,
    `unit_price` INT UNSIGNED NOT NULL DEFAULT 0,
    `quantity`   SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    `total`      INT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    KEY `idx_order_items_order` (`order_id`),
    CONSTRAINT `fk_order_items_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_order_items_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `loyalty_transactions` (
    `id`            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `tenant_id`     INT UNSIGNED NOT NULL,
    `customer_id`   BIGINT UNSIGNED NOT NULL,
    `order_id`      BIGINT UNSIGNED NULL,
    `points`        INT NOT NULL,
    `reason`        ENUM('signup','purchase','redemption','adjustment') NOT NULL,
    `balance_after` INT UNSIGNED NOT NULL,
    `note`          VARCHAR(255) NOT NULL DEFAULT '',
    `created_by`    INT UNSIGNED NULL,
    `created_at`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_loyalty_customer` (`customer_id`, `created_at`),
    KEY `idx_loyalty_tenant` (`tenant_id`, `created_at`),
    CONSTRAINT `fk_loyalty_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_loyalty_order` FOREIGN KEY (`order_id`) REFERENCES `orders` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_loyalty_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_loyalty_user` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `rewards` (
    `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `tenant_id`   INT UNSIGNED NOT NULL,
    `title`       VARCHAR(120) NOT NULL,
    `description` VARCHAR(255) NOT NULL DEFAULT '',
    `points_cost` INT UNSIGNED NOT NULL,
    `stock`       INT UNSIGNED NULL,
    `is_active`   TINYINT(1) NOT NULL DEFAULT 1,
    `created_at`  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_rewards_tenant` (`tenant_id`, `is_active`),
    CONSTRAINT `fk_rewards_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `reward_redemptions` (
    `id`           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `tenant_id`    INT UNSIGNED NOT NULL,
    `reward_id`    INT UNSIGNED NOT NULL,
    `customer_id`  BIGINT UNSIGNED NOT NULL,
    `points_spent` INT UNSIGNED NOT NULL,
    `code`         VARCHAR(20) NOT NULL,
    `status`       ENUM('pending','used','canceled') NOT NULL DEFAULT 'pending',
    `redeemed_at`  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `used_at`      DATETIME NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_redemptions_code` (`code`),
    KEY `idx_redemptions_customer` (`customer_id`, `redeemed_at`),
    CONSTRAINT `fk_redemptions_reward` FOREIGN KEY (`reward_id`) REFERENCES `rewards` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_redemptions_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_redemptions_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
--  In-app advertising (اپ سراغ)
-- ----------------------------------------------------------------------------
CREATE TABLE `ad_campaigns` (
    `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `tenant_id`   INT UNSIGNED NOT NULL,
    `title`       VARCHAR(120) NOT NULL,
    `description` VARCHAR(500) NOT NULL DEFAULT '',
    `image`       VARCHAR(255) NULL,
    `cta_url`     VARCHAR(500) NULL,
    `placement`   ENUM('app_home','app_search','app_nearby') NOT NULL DEFAULT 'app_home',
    `budget`      INT UNSIGNED NOT NULL DEFAULT 0,
    `spent`       INT UNSIGNED NOT NULL DEFAULT 0,
    `starts_at`   DATETIME NOT NULL,
    `ends_at`     DATETIME NOT NULL,
    `status`      ENUM('draft','active','paused','ended') NOT NULL DEFAULT 'draft',
    `impressions` INT UNSIGNED NOT NULL DEFAULT 0,
    `clicks`      INT UNSIGNED NOT NULL DEFAULT 0,
    `created_at`  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_ads_status_placement` (`status`, `placement`, `starts_at`, `ends_at`),
    KEY `idx_ads_tenant` (`tenant_id`),
    CONSTRAINT `fk_ads_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `ad_events` (
    `id`          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `campaign_id` INT UNSIGNED NOT NULL,
    `type`        ENUM('impression','click') NOT NULL,
    `ip_hash`     CHAR(64) NOT NULL,
    `created_at`  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_ad_events_campaign` (`campaign_id`, `type`, `created_at`),
    CONSTRAINT `fk_ad_events_campaign` FOREIGN KEY (`campaign_id`) REFERENCES `ad_campaigns` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
--  Contact messages
-- ----------------------------------------------------------------------------
CREATE TABLE `contact_messages` (
    `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name`       VARCHAR(120) NOT NULL,
    `contact`    VARCHAR(190) NOT NULL,
    `subject`    VARCHAR(120) NOT NULL DEFAULT '',
    `message`    TEXT NOT NULL,
    `ip_hash`    CHAR(64) NOT NULL,
    `user_agent` VARCHAR(255) NOT NULL DEFAULT '',
    `status`     ENUM('new','read','archived') NOT NULL DEFAULT 'new',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_contact_status` (`status`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
--  Subscriptions & payments (gateway is not connected yet)
-- ----------------------------------------------------------------------------
CREATE TABLE `subscriptions` (
    `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `tenant_id`  INT UNSIGNED NOT NULL,
    `product_id` INT UNSIGNED NULL,
    `plan_id`    TINYINT UNSIGNED NOT NULL,
    `billing`    ENUM('monthly','yearly') NOT NULL DEFAULT 'monthly',
    `price`      INT UNSIGNED NOT NULL DEFAULT 0,
    `starts_at`  DATE NOT NULL,
    `ends_at`    DATE NOT NULL,
    `canceled_at` DATETIME NULL,
    `status`     ENUM('trial','active','expired','canceled') NOT NULL DEFAULT 'trial',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_subscriptions_tenant` (`tenant_id`, `status`),
    CONSTRAINT `fk_subscriptions_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_subscriptions_plan` FOREIGN KEY (`plan_id`) REFERENCES `plans` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `payments` (
    `id`              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `tenant_id`       INT UNSIGNED NOT NULL,
    `subscription_id` INT UNSIGNED NULL,
    `amount`          INT UNSIGNED NOT NULL,
    `gateway`         VARCHAR(30) NOT NULL DEFAULT 'manual',
    `reference`       VARCHAR(100) NULL,
    `status`          ENUM('pending','paid','failed','refunded') NOT NULL DEFAULT 'pending',
    `paid_at`         DATETIME NULL,
    `meta`            JSON NULL,
    `created_at`      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_payments_reference` (`gateway`, `reference`),
    KEY `idx_payments_tenant` (`tenant_id`, `status`),
    CONSTRAINT `fk_payments_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_payments_subscription` FOREIGN KEY (`subscription_id`) REFERENCES `subscriptions` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
--  Audit log (security-relevant actions)
-- ----------------------------------------------------------------------------
CREATE TABLE `audit_logs` (
    `id`         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id`    INT UNSIGNED NULL,
    `tenant_id`  INT UNSIGNED NULL,
    `action`     VARCHAR(80) NOT NULL,
    `entity`     VARCHAR(40) NULL,
    `entity_id`  BIGINT UNSIGNED NULL,
    `ip_hash`    CHAR(64) NULL,
    `meta`       JSON NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_audit_tenant` (`tenant_id`, `created_at`),
    KEY `idx_audit_user` (`user_id`, `created_at`),
    CONSTRAINT `fk_audit_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT `fk_audit_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
--  Uploaded files (stored outside the web root, served by media.php)
-- ----------------------------------------------------------------------------
CREATE TABLE `uploaded_files` (
    `id`            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `tenant_id`     INT UNSIGNED NULL,
    `user_id`       INT UNSIGNED NULL,
    `path`          VARCHAR(255) NOT NULL,
    `mime`          VARCHAR(80) NOT NULL,
    `size`          INT UNSIGNED NOT NULL DEFAULT 0,
    `original_name` VARCHAR(255) NOT NULL DEFAULT '',
    `created_at`    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_files_tenant` (`tenant_id`),
    CONSTRAINT `fk_files_tenant` FOREIGN KEY (`tenant_id`) REFERENCES `tenants` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT `fk_files_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
--  Settings (key/value)
-- ----------------------------------------------------------------------------
CREATE TABLE `settings` (
    `key`        VARCHAR(80) NOT NULL,
    `value`      TEXT NULL,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


CREATE TABLE industries (
 id INT UNSIGNED NOT NULL AUTO_INCREMENT,slug VARCHAR(80) NOT NULL,name VARCHAR(120) NOT NULL,description VARCHAR(500) NOT NULL DEFAULT '',
 status ENUM('development','testing','published','disabled') NOT NULL DEFAULT 'development',sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(id),UNIQUE KEY uq_industries_slug(slug),KEY idx_industries_status(status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE saas_products (
 id INT UNSIGNED NOT NULL AUTO_INCREMENT,industry_id INT UNSIGNED NOT NULL,slug VARCHAR(80) NOT NULL,name VARCHAR(120) NOT NULL,
 description VARCHAR(500) NOT NULL DEFAULT '',status ENUM('development','testing','published','disabled') NOT NULL DEFAULT 'development',
 version INT UNSIGNED NOT NULL DEFAULT 1,sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(id),UNIQUE KEY uq_saas_products_slug(slug),KEY idx_saas_products_industry_status(industry_id,status),
 CONSTRAINT fk_saas_products_industry FOREIGN KEY(industry_id) REFERENCES industries(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE modules (
 id INT UNSIGNED NOT NULL AUTO_INCREMENT,slug VARCHAR(100) NOT NULL,name VARCHAR(120) NOT NULL,version VARCHAR(30) NOT NULL DEFAULT '1.0.0',
 status ENUM('development','testing','published','disabled') NOT NULL DEFAULT 'development',manifest_json JSON NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(id),UNIQUE KEY uq_modules_slug(slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE module_versions (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,module_id INT UNSIGNED NOT NULL,version VARCHAR(30) NOT NULL,
 core_constraint VARCHAR(80) NOT NULL DEFAULT '*',manifest_json JSON NOT NULL,manifest_checksum CHAR(64) NOT NULL,
 status ENUM('development','testing','published','disabled') NOT NULL DEFAULT 'development',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,PRIMARY KEY(id),
 UNIQUE KEY uq_module_versions_module_version(module_id,version),KEY idx_module_versions_status(status),
 CONSTRAINT fk_module_versions_module FOREIGN KEY(module_id) REFERENCES modules(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE module_dependencies (
 module_version_id BIGINT UNSIGNED NOT NULL,dependency_module_id INT UNSIGNED NOT NULL,
 version_constraint VARCHAR(80) NOT NULL DEFAULT '*',dependency_type ENUM('required','optional','conflicts') NOT NULL DEFAULT 'required',
 PRIMARY KEY(module_version_id,dependency_module_id),KEY idx_module_dependencies_target(dependency_module_id),
 CONSTRAINT fk_module_dependencies_version FOREIGN KEY(module_version_id) REFERENCES module_versions(id) ON DELETE CASCADE,
 CONSTRAINT fk_module_dependencies_module FOREIGN KEY(dependency_module_id) REFERENCES modules(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE product_modules (
 product_id INT UNSIGNED NOT NULL,module_id INT UNSIGNED NOT NULL,is_required TINYINT(1) NOT NULL DEFAULT 0,
 version_constraint VARCHAR(80) NOT NULL DEFAULT '*',is_enabled TINYINT(1) NOT NULL DEFAULT 1,config_json JSON NULL,
 PRIMARY KEY(product_id,module_id),
 CONSTRAINT fk_product_modules_product FOREIGN KEY(product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
 CONSTRAINT fk_product_modules_module FOREIGN KEY(module_id) REFERENCES modules(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE industry_modules (
 industry_id INT UNSIGNED NOT NULL,module_id INT UNSIGNED NOT NULL,
 requirement ENUM('required','recommended','optional') NOT NULL DEFAULT 'optional',
 enabled_by_default TINYINT(1) NOT NULL DEFAULT 0,config_schema_json JSON NULL,sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
 PRIMARY KEY(industry_id,module_id),
 CONSTRAINT fk_industry_modules_industry FOREIGN KEY(industry_id) REFERENCES industries(id) ON DELETE CASCADE,
 CONSTRAINT fk_industry_modules_module FOREIGN KEY(module_id) REFERENCES modules(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE tenant_memberships (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,tenant_id INT UNSIGNED NOT NULL,user_id INT UNSIGNED NOT NULL,
 status ENUM('invited','active','suspended','revoked') NOT NULL DEFAULT 'invited',
 branch_scope_mode ENUM('all','selected') NOT NULL DEFAULT 'all',joined_at DATETIME NULL,revoked_at DATETIME NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(id),UNIQUE KEY uq_membership_tenant_user(tenant_id,user_id),KEY idx_membership_user_status(user_id,status),
 CONSTRAINT fk_membership_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
 CONSTRAINT fk_membership_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE roles (
 id INT UNSIGNED NOT NULL AUTO_INCREMENT,tenant_id INT UNSIGNED NULL,slug VARCHAR(80) NOT NULL,name VARCHAR(120) NOT NULL,
 description VARCHAR(255) NOT NULL DEFAULT '',is_system TINYINT(1) NOT NULL DEFAULT 0,status ENUM('active','disabled') NOT NULL DEFAULT 'active',
 PRIMARY KEY(id),UNIQUE KEY uq_roles_tenant_slug(tenant_id,slug),KEY idx_roles_slug(slug),
 CONSTRAINT fk_roles_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE permissions (
 id INT UNSIGNED NOT NULL AUTO_INCREMENT,slug VARCHAR(120) NOT NULL,name VARCHAR(120) NOT NULL,description VARCHAR(255) NOT NULL DEFAULT '',
 PRIMARY KEY(id),UNIQUE KEY uq_permissions_slug(slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE module_permissions (
 module_id INT UNSIGNED NOT NULL,permission_id INT UNSIGNED NOT NULL,PRIMARY KEY(module_id,permission_id),
 CONSTRAINT fk_module_permissions_module FOREIGN KEY(module_id) REFERENCES modules(id) ON DELETE CASCADE,
 CONSTRAINT fk_module_permissions_permission FOREIGN KEY(permission_id) REFERENCES permissions(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE role_permissions (
 role_id INT UNSIGNED NOT NULL,permission_id INT UNSIGNED NOT NULL,PRIMARY KEY(role_id,permission_id),
 CONSTRAINT fk_role_permissions_role FOREIGN KEY(role_id) REFERENCES roles(id) ON DELETE CASCADE,
 CONSTRAINT fk_role_permissions_permission FOREIGN KEY(permission_id) REFERENCES permissions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE membership_roles (
 membership_id BIGINT UNSIGNED NOT NULL,role_id INT UNSIGNED NOT NULL,PRIMARY KEY(membership_id,role_id),
 CONSTRAINT fk_membership_roles_membership FOREIGN KEY(membership_id) REFERENCES tenant_memberships(id) ON DELETE CASCADE,
 CONSTRAINT fk_membership_roles_role FOREIGN KEY(role_id) REFERENCES roles(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE branches (
 id INT UNSIGNED NOT NULL AUTO_INCREMENT,tenant_id INT UNSIGNED NOT NULL,name VARCHAR(120) NOT NULL,slug VARCHAR(60) NOT NULL,
 status ENUM('active','inactive','archived') NOT NULL DEFAULT 'active',address VARCHAR(255) NOT NULL DEFAULT '',phone VARCHAR(20) NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(id),UNIQUE KEY uq_branches_tenant_slug(tenant_id,slug),KEY idx_branches_tenant_status(tenant_id,status),
 CONSTRAINT fk_branches_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE membership_branch_scopes (
 membership_id BIGINT UNSIGNED NOT NULL,branch_id INT UNSIGNED NOT NULL,PRIMARY KEY(membership_id,branch_id),
 CONSTRAINT fk_branch_scope_membership FOREIGN KEY(membership_id) REFERENCES tenant_memberships(id) ON DELETE CASCADE,
 CONSTRAINT fk_branch_scope_branch FOREIGN KEY(branch_id) REFERENCES branches(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE features (
 id INT UNSIGNED NOT NULL AUTO_INCREMENT,feature_key VARCHAR(120) NOT NULL,name VARCHAR(120) NOT NULL,
 value_type ENUM('boolean','integer','json') NOT NULL DEFAULT 'boolean',description VARCHAR(255) NOT NULL DEFAULT '',
 PRIMARY KEY(id),UNIQUE KEY uq_features_key(feature_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE module_entitlements (
 module_id INT UNSIGNED NOT NULL,feature_key VARCHAR(120) NOT NULL,is_required TINYINT(1) NOT NULL DEFAULT 1,
 PRIMARY KEY(module_id,feature_key),
 CONSTRAINT fk_module_entitlements_module FOREIGN KEY(module_id) REFERENCES modules(id) ON DELETE CASCADE,
 CONSTRAINT fk_module_entitlements_feature FOREIGN KEY(feature_key) REFERENCES features(feature_key) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE industry_capabilities (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,industry_id INT UNSIGNED NOT NULL,capability_key VARCHAR(120) NOT NULL,
 name VARCHAR(120) NOT NULL,description VARCHAR(500) NOT NULL DEFAULT '',capability_group VARCHAR(60) NOT NULL DEFAULT 'operations',
 delivery_status ENUM('planned','available','deprecated') NOT NULL DEFAULT 'planned',entitlement_key VARCHAR(120) NULL,
 metadata_json JSON NULL,sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(id),UNIQUE KEY uq_industry_capabilities_key(industry_id,capability_key),
 KEY idx_industry_capabilities_status(industry_id,delivery_status),KEY idx_industry_capabilities_entitlement(entitlement_key),
 CONSTRAINT fk_industry_capabilities_industry FOREIGN KEY(industry_id) REFERENCES industries(id) ON DELETE CASCADE,
 CONSTRAINT fk_industry_capabilities_entitlement FOREIGN KEY(entitlement_key) REFERENCES features(feature_key) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE module_capabilities (
 module_id INT UNSIGNED NOT NULL,capability_id BIGINT UNSIGNED NOT NULL,
 capability_mode ENUM('provides','extends','requires') NOT NULL DEFAULT 'provides',
 PRIMARY KEY(module_id,capability_id),
 CONSTRAINT fk_module_capabilities_module FOREIGN KEY(module_id) REFERENCES modules(id) ON DELETE CASCADE,
 CONSTRAINT fk_module_capabilities_capability FOREIGN KEY(capability_id) REFERENCES industry_capabilities(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE tenant_module_settings (
 tenant_id INT UNSIGNED NOT NULL,product_id INT UNSIGNED NOT NULL,module_id INT UNSIGNED NOT NULL,
 branch_id INT UNSIGNED NOT NULL DEFAULT 0,settings_json JSON NOT NULL,version INT UNSIGNED NOT NULL DEFAULT 1,
 updated_by INT UNSIGNED NULL,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(tenant_id,product_id,module_id,branch_id),KEY idx_tenant_module_settings_branch(tenant_id,branch_id),
 CONSTRAINT fk_tenant_module_settings_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
 CONSTRAINT fk_tenant_module_settings_product FOREIGN KEY(product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
 CONSTRAINT fk_tenant_module_settings_module FOREIGN KEY(module_id) REFERENCES modules(id) ON DELETE RESTRICT,
 CONSTRAINT fk_tenant_module_settings_updated_by FOREIGN KEY(updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE plan_entitlements (
 plan_id TINYINT UNSIGNED NOT NULL,feature_key VARCHAR(120) NOT NULL,value_json JSON NOT NULL,PRIMARY KEY(plan_id,feature_key),
 CONSTRAINT fk_plan_entitlements_plan FOREIGN KEY(plan_id) REFERENCES plans(id) ON DELETE CASCADE,
 CONSTRAINT fk_plan_entitlements_feature FOREIGN KEY(feature_key) REFERENCES features(feature_key) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE subscription_entitlements (
 subscription_id INT UNSIGNED NOT NULL,feature_key VARCHAR(120) NOT NULL,value_json JSON NOT NULL,source_version INT UNSIGNED NOT NULL DEFAULT 1,
 PRIMARY KEY(subscription_id,feature_key),CONSTRAINT fk_subscription_entitlements_subscription FOREIGN KEY(subscription_id) REFERENCES subscriptions(id) ON DELETE CASCADE,
 CONSTRAINT fk_subscription_entitlements_feature FOREIGN KEY(feature_key) REFERENCES features(feature_key) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE subscription_entitlement_snapshots (
 subscription_id INT UNSIGNED NOT NULL,plan_version INT UNSIGNED NOT NULL,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(subscription_id),CONSTRAINT fk_entitlement_snapshot_subscription FOREIGN KEY(subscription_id) REFERENCES subscriptions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE subscription_history (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,subscription_id INT UNSIGNED NOT NULL,tenant_id INT UNSIGNED NOT NULL,
 actor_user_id INT UNSIGNED NULL,action VARCHAR(40) NOT NULL,snapshot_json JSON NULL,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),KEY idx_subscription_history_tenant(tenant_id,created_at),
 CONSTRAINT fk_subscription_history_subscription FOREIGN KEY(subscription_id) REFERENCES subscriptions(id) ON DELETE CASCADE,
 CONSTRAINT fk_subscription_history_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
 CONSTRAINT fk_subscription_history_actor FOREIGN KEY(actor_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE schema_migrations (
 migration VARCHAR(190) NOT NULL PRIMARY KEY,applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE audit_events (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,tenant_id INT UNSIGNED NULL,actor_user_id INT UNSIGNED NULL,event_key VARCHAR(120) NOT NULL,
 subject_type VARCHAR(60) NULL,subject_id BIGINT UNSIGNED NULL,payload_json JSON NULL,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),KEY idx_audit_events_tenant_time(tenant_id,created_at),KEY idx_audit_events_actor_time(actor_user_id,created_at),
 CONSTRAINT fk_audit_events_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE SET NULL,
 CONSTRAINT fk_audit_events_actor FOREIGN KEY(actor_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE tenants ADD CONSTRAINT fk_tenants_industry FOREIGN KEY(industry_id) REFERENCES industries(id) ON DELETE SET NULL;
ALTER TABLE plans ADD CONSTRAINT fk_plans_product FOREIGN KEY(product_id) REFERENCES saas_products(id) ON DELETE SET NULL;
ALTER TABLE subscriptions ADD CONSTRAINT fk_subscriptions_product FOREIGN KEY(product_id) REFERENCES saas_products(id) ON DELETE SET NULL;

INSERT IGNORE INTO industries(slug,name,status,sort_order) VALUES
('restaurant','رستوران و فست‌فود','development',10),('cafe','کافه','development',20),('education','آموزشگاه و مدرسه','development',30),
('salon','سالن زیبایی و آرایشگاه','development',40),('gym','باشگاه ورزشی','development',50),('clinic','کلینیک و مرکز درمانی','development',60),
('apparel','فروشگاه پوشاک','development',70),('real-estate','املاک','development',80),('travel-agency','آژانس مسافرتی','development',90),
('hotel','هتل و اقامتگاه','development',100),('auto-repair','تعمیرگاه خودرو','development',110),('car-wash','کارواش','development',120),
('pet-shop','پت‌شاپ','development',130),('veterinary','دامپزشکی','development',140),('bakery','قنادی و شیرینی‌فروشی','development',150),
('florist','گل‌فروشی','development',160),('laundry','خشکشویی','development',170),('cleaning','خدمات نظافت','development',180),
('photography','عکاسی و آتلیه','development',190),('event-venue','تالار و تشریفات','development',200),
('service-company','شرکت خدماتی','development',210),('other','سایر / محصول عمومی','development',999);

INSERT IGNORE INTO module_versions (module_id,version,core_constraint,manifest_json,manifest_checksum,status)
SELECT id,version,'*',manifest_json,SHA2(CAST(manifest_json AS CHAR),256),status FROM modules;

INSERT IGNORE INTO saas_products (industry_id, slug, name, description, status, sort_order)
SELECT i.id, p.slug, p.name, p.description, 'development', p.sort_order
FROM (
    SELECT 'restaurant' industry_slug,'restaurant-management' slug,'مدیریت رستوران و فست‌فود' name,'محصول صنفی رستوران و فست‌فود' description,10 sort_order
    UNION ALL SELECT 'cafe','cafe-management','مدیریت کافه','محصول صنفی کافه',20
    UNION ALL SELECT 'education','education-management','مدیریت آموزشگاه و مدرسه','محصول صنفی آموزش و آموزشگاه',30
    UNION ALL SELECT 'salon','salon-management','مدیریت سالن زیبایی','محصول صنفی سالن زیبایی و آرایشگاه',40
    UNION ALL SELECT 'gym','gym-management','مدیریت باشگاه ورزشی','محصول صنفی باشگاه و مجموعه ورزشی',50
    UNION ALL SELECT 'clinic','clinic-management','مدیریت کلینیک','محصول اداری کلینیک و مرکز درمانی؛ بدون فرض پیاده‌سازی پرونده پزشکی',60
    UNION ALL SELECT 'apparel','apparel-management','مدیریت فروشگاه پوشاک','محصول صنفی خرده‌فروشی پوشاک',70
    UNION ALL SELECT 'real-estate','real-estate-management','مدیریت املاک','محصول صنفی مشاوران املاک',80
    UNION ALL SELECT 'travel-agency','travel-agency-management','مدیریت آژانس مسافرتی','محصول صنفی آژانس مسافرتی',90
    UNION ALL SELECT 'hotel','hotel-management','مدیریت هتل و اقامتگاه','محصول صنفی اقامت و هتلداری',100
    UNION ALL SELECT 'auto-repair','auto-repair-management','مدیریت تعمیرگاه خودرو','محصول صنفی تعمیرگاه و خدمات خودرو',110
    UNION ALL SELECT 'car-wash','car-wash-management','مدیریت کارواش','محصول صنفی کارواش',120
    UNION ALL SELECT 'pet-shop','pet-shop-management','مدیریت پت‌شاپ','محصول صنفی فروشگاه حیوانات خانگی',130
    UNION ALL SELECT 'veterinary','veterinary-management','مدیریت دامپزشکی','محصول صنفی کلینیک دامپزشکی؛ داده درمانی نیازمند سیاست مستقل',140
    UNION ALL SELECT 'bakery','bakery-management','مدیریت قنادی و شیرینی‌فروشی','محصول صنفی قنادی و تولید سفارشی',150
    UNION ALL SELECT 'florist','florist-management','مدیریت گل‌فروشی','محصول صنفی گل‌فروشی و سفارش مناسبتی',160
    UNION ALL SELECT 'laundry','laundry-management','مدیریت خشکشویی','محصول صنفی پذیرش و گردش کار خشکشویی',170
    UNION ALL SELECT 'cleaning','cleaning-management','مدیریت خدمات نظافت','محصول صنفی زمان‌بندی و اجرای خدمات نظافت',180
    UNION ALL SELECT 'photography','photography-management','مدیریت آتلیه عکاسی','محصول صنفی پروژه و رزرو آتلیه',190
    UNION ALL SELECT 'event-venue','event-venue-management','مدیریت تالار و تشریفات','محصول صنفی رویداد، سالن و خدمات',200
    UNION ALL SELECT 'service-company','field-service-management','مدیریت شرکت خدماتی','محصول صنفی درخواست کار و عملیات میدانی',210
) p
JOIN industries i ON i.slug = p.industry_slug;

-- Capability registry is intentionally marked planned until a real module implements it.
INSERT IGNORE INTO industry_capabilities
    (industry_id, capability_key, name, description, capability_group, delivery_status, sort_order)
SELECT i.id, c.capability_key, c.name, c.description, c.capability_group, 'planned', c.sort_order
FROM (
    SELECT 'restaurant' industry_slug,'restaurant.orders' capability_key,'مدیریت سفارش' name,'ثبت، پیگیری و گردش وضعیت سفارش‌های رستوران' description,'operations' capability_group,10 sort_order
    UNION ALL SELECT 'restaurant','restaurant.tables','مدیریت میز','میزها، ظرفیت و سرویس حضوری','operations',20
    UNION ALL SELECT 'restaurant','restaurant.kitchen','گردش آشپزخانه','آماده‌سازی، صف و تحویل سفارش','workflow',30
    UNION ALL SELECT 'cafe','cafe.orders','سفارش کافه','سفارش حضوری، بیرون‌بر و پیش‌سفارش','operations',10
    UNION ALL SELECT 'cafe','cafe.menu','منوی کافه','منو، دسته‌بندی و آیتم‌های نوشیدنی و خوراکی','catalog',20
    UNION ALL SELECT 'cafe','cafe.ingredients','مواد اولیه','رسپی و مصرف مواد اولیه','inventory',30
    UNION ALL SELECT 'education','education.students','هنرجو و دانش‌آموز','ثبت‌نام و پرونده آموزشی','records',10
    UNION ALL SELECT 'education','education.courses','دوره و کلاس','دوره، ترم، کلاس و ظرفیت','scheduling',20
    UNION ALL SELECT 'education','education.attendance','حضور و غیاب','ثبت حضور و گزارش آموزشی','workflow',30
    UNION ALL SELECT 'salon','salon.appointments','نوبت‌دهی','تقویم و مدیریت نوبت خدمات','scheduling',10
    UNION ALL SELECT 'salon','salon.staff','متخصصان','تخصص، شیفت و تخصیص ارائه‌دهنده خدمت','people',20
    UNION ALL SELECT 'salon','salon.commissions','کمیسیون','محاسبه سهم متخصصان','finance',30
    UNION ALL SELECT 'gym','gym.memberships','عضویت ورزشی','قرارداد عضویت و اعتبار جلسات','membership',10
    UNION ALL SELECT 'gym','gym.classes','کلاس و سانس','ظرفیت کلاس و برنامه سانس‌ها','scheduling',20
    UNION ALL SELECT 'gym','gym.checkins','ورود اعضا','کنترل حضور و اعتبار عضویت','workflow',30
    UNION ALL SELECT 'clinic','clinic.appointments','نوبت و پذیرش','نوبت‌دهی و پذیرش اداری؛ نه پرونده پزشکی','scheduling',10
    UNION ALL SELECT 'clinic','clinic.providers','پزشک و شیفت','مدیریت ارائه‌دهنده خدمت و برنامه حضور','people',20
    UNION ALL SELECT 'clinic','clinic.consent','کنترل داده حساس','الزامات دسترسی و ثبت ممیزی برای داده حساس','security',30
    UNION ALL SELECT 'apparel','apparel.catalog','کالا و تنوع','کالا، سایز، رنگ و SKU','catalog',10
    UNION ALL SELECT 'apparel','apparel.inventory','موجودی و انبار','موجودی، انتقال و شمارش','inventory',20
    UNION ALL SELECT 'apparel','apparel.returns','مرجوعی','مرجوعی و تعویض کالا','workflow',30
    UNION ALL SELECT 'real-estate','real_estate.listings','فایل ملک','مشخصات و وضعیت فایل‌های ملکی','records',10
    UNION ALL SELECT 'real-estate','real_estate.leads','سرنخ و پیگیری','مدیریت سرنخ، تماس و مذاکره','crm',20
    UNION ALL SELECT 'real-estate','real_estate.viewings','بازدید ملک','زمان‌بندی بازدید و نتیجه آن','scheduling',30
    UNION ALL SELECT 'travel-agency','travel.bookings','رزرو سفر','رزرو تور، بلیت و خدمات سفر','booking',10
    UNION ALL SELECT 'travel-agency','travel.passengers','مسافران','اطلاعات مسافر و همراهان','records',20
    UNION ALL SELECT 'travel-agency','travel.documents','مدارک سفر','مدیریت مدارک و مهلت‌های مرتبط','documents',30
    UNION ALL SELECT 'hotel','hotel.rooms','اتاق و ظرفیت','تعریف اتاق، نوع و ظرفیت اقامت','inventory',10
    UNION ALL SELECT 'hotel','hotel.reservations','رزرو اقامت','رزرو، ورود و خروج مهمان','booking',20
    UNION ALL SELECT 'hotel','hotel.guest-services','خدمات مهمان','درخواست‌ها و خدمات حین اقامت','workflow',30
    UNION ALL SELECT 'auto-repair','workshop.vehicles','خودرو و پذیرش','پروفایل خودرو و پذیرش تعمیرگاه','records',10
    UNION ALL SELECT 'auto-repair','workshop.work-orders','دستورکار','تشخیص، عملیات و تأیید خدمت','workflow',20
    UNION ALL SELECT 'auto-repair','workshop.parts','قطعات','قطعات مصرفی و موجودی','inventory',30
    UNION ALL SELECT 'car-wash','carwash.queue','صف خدمات','صف و نوبت خودروها','workflow',10
    UNION ALL SELECT 'car-wash','carwash.services','خدمات و بسته‌ها','تعریف خدمت و بسته شست‌وشو','catalog',20
    UNION ALL SELECT 'car-wash','carwash.credits','اعتبار مشتری','اعتبار و دفعات استفاده از بسته','membership',30
    UNION ALL SELECT 'pet-shop','petshop.catalog','کالاهای حیوانات','کالا، دسته‌بندی و مشخصات محصول','catalog',10
    UNION ALL SELECT 'pet-shop','petshop.inventory','موجودی فروشگاه','موجودی و تأمین کالا','inventory',20
    UNION ALL SELECT 'pet-shop','petshop.orders','سفارش فروشگاه','سفارش و تحویل کالا','operations',30
    UNION ALL SELECT 'veterinary','veterinary.patients','حیوان و سرپرست','پروفایل حیوان و سرپرست آن','records',10
    UNION ALL SELECT 'veterinary','veterinary.visits','مراجعه دامپزشکی','نوبت و سوابق مراجعه با دسترسی محدود','workflow',20
    UNION ALL SELECT 'veterinary','veterinary.medical-records','پرونده درمانی','داده درمانی حساس با سیاست امنیتی مستقل','sensitive-data',30
    UNION ALL SELECT 'bakery','bakery.custom-orders','سفارش سفارشی','سفارش کیک و محصولات سفارشی با موعد تحویل','booking',10
    UNION ALL SELECT 'bakery','bakery.production','برنامه تولید','برنامه تولید و ظرفیت آماده‌سازی','workflow',20
    UNION ALL SELECT 'bakery','bakery.ingredients','مواد اولیه','مواد اولیه و مصرف تولید','inventory',30
    UNION ALL SELECT 'florist','florist.orders','سفارش گل','سفارش ترکیبی و شخصی‌سازی‌شده','operations',10
    UNION ALL SELECT 'florist','florist.occasions','مناسبت‌ها','مناسبت، پیام و زمان تحویل','booking',20
    UNION ALL SELECT 'florist','florist.delivery','تحویل سفارش','آدرس و وضعیت تحویل','workflow',30
    UNION ALL SELECT 'laundry','laundry.intake','پذیرش اقلام','ثبت اقلام، تعداد و رسید پذیرش','records',10
    UNION ALL SELECT 'laundry','laundry.processing','مراحل پردازش','گردش کار شست‌وشو و آماده‌سازی','workflow',20
    UNION ALL SELECT 'laundry','laundry.delivery','تحویل سفارش','آماده‌سازی و تحویل به مشتری','operations',30
    UNION ALL SELECT 'cleaning','cleaning.requests','درخواست خدمت','ثبت درخواست، محل و نوع خدمت','operations',10
    UNION ALL SELECT 'cleaning','cleaning.scheduling','زمان‌بندی نیرو','برنامه‌ریزی نیرو و زمان اجرا','scheduling',20
    UNION ALL SELECT 'cleaning','cleaning.checklists','چک‌لیست اجرا','چک‌لیست کیفیت و تأیید انجام کار','workflow',30
    UNION ALL SELECT 'photography','studio.projects','پروژه عکاسی','پروژه، مشتری و مراحل تحویل','records',10
    UNION ALL SELECT 'photography','studio.bookings','رزرو جلسه','تقویم و رزرو عکاسی','scheduling',20
    UNION ALL SELECT 'photography','studio.deliverables','فایل و خروجی','مدیریت فایل و تحویل امن خروجی','files',30
    UNION ALL SELECT 'event-venue','events.bookings','رزرو رویداد','تاریخ، سالن و رزرو رویداد','booking',10
    UNION ALL SELECT 'event-venue','events.packages','پکیج خدمات','خدمات، پکیج و منابع رویداد','catalog',20
    UNION ALL SELECT 'event-venue','events.contracts','قرارداد رویداد','قرارداد و تعهدات سفارش','documents',30
    UNION ALL SELECT 'service-company','fieldservice.work-orders','درخواست و دستورکار','درخواست مشتری و تخصیص تکنسین','workflow',10
    UNION ALL SELECT 'service-company','fieldservice.dispatch','اعزام نیرو','برنامه‌ریزی و اعزام نیروی میدانی','scheduling',20
    UNION ALL SELECT 'service-company','fieldservice.sla','SLA و گزارش','تعهد زمانی و گزارش اجرای خدمت','reporting',30
) c
JOIN industries i ON i.slug = c.industry_slug;
INSERT IGNORE INTO saas_products(industry_id,slug,name,status) SELECT id,'menuchi-core','هسته محصولات منوچی','development' FROM industries WHERE slug='other';
UPDATE tenants t JOIN industries i ON i.slug=CASE t.category WHEN 'dessert' THEN 'bakery' ELSE t.category END SET t.industry_id=i.id WHERE t.industry_id IS NULL;
INSERT IGNORE INTO roles(tenant_id,slug,name,is_system) VALUES (NULL,'owner','مالک کسب‌وکار',1),(NULL,'manager','مدیر',1),(NULL,'staff','کارمند',1),(NULL,'platform_admin','مدیر پلتفرم',1);
INSERT IGNORE INTO permissions(slug,name) VALUES
('tenant.view','مشاهده کسب‌وکار'),('tenant.manage','مدیریت کسب‌وکار'),('members.view','مشاهده اعضا'),('members.manage','مدیریت اعضا'),
('branches.view','مشاهده شعب'),('branches.manage','مدیریت شعب'),('catalog.view','مشاهده کاتالوگ'),('catalog.manage','مدیریت کاتالوگ'),
('subscription.view','مشاهده اشتراک'),('subscription.manage','مدیریت اشتراک'),('reports.view','مشاهده گزارش‌ها'),('settings.manage','مدیریت تنظیمات'),
('menu.view','مشاهده منو'),('menu.manage','مدیریت منو'),('categories.manage','مدیریت دسته‌ها'),('products.manage','مدیریت محصولات'),
('orders.view','مشاهده سفارش‌ها'),('orders.update','به‌روزرسانی سفارش‌ها'),('orders.manage','مدیریت سفارش‌ها'),('customers.manage','مدیریت مشتریان'),
('rewards.manage','مدیریت وفاداری'),('campaigns.manage','مدیریت کمپین‌ها'),('uploads.manage','مدیریت فایل‌ها'),('tables.manage','مدیریت میزها'),('users.manage','مدیریت کاربران');
INSERT IGNORE INTO role_permissions(role_id,permission_id) SELECT r.id,p.id FROM roles r CROSS JOIN permissions p WHERE r.tenant_id IS NULL AND r.slug IN ('owner','platform_admin');
INSERT IGNORE INTO role_permissions(role_id,permission_id) SELECT r.id,p.id FROM roles r JOIN permissions p WHERE r.tenant_id IS NULL AND r.slug='manager' AND p.slug IN ('tenant.view','members.view','branches.view','catalog.view','catalog.manage','subscription.view','reports.view','menu.view','menu.manage','categories.manage','products.manage','orders.view','orders.update','orders.manage','customers.manage','rewards.manage','campaigns.manage','uploads.manage','tables.manage','users.manage');
INSERT IGNORE INTO role_permissions(role_id,permission_id) SELECT r.id,p.id FROM roles r JOIN permissions p WHERE r.tenant_id IS NULL AND r.slug='staff' AND p.slug IN ('tenant.view','catalog.view','reports.view','menu.view','orders.view','orders.update');
INSERT IGNORE INTO tenant_memberships(tenant_id,user_id,status,joined_at) SELECT tenant_id,id,'active',created_at FROM users WHERE tenant_id IS NOT NULL;
INSERT IGNORE INTO membership_roles(membership_id,role_id) SELECT tm.id,r.id FROM tenant_memberships tm JOIN users u ON u.id=tm.user_id JOIN roles r ON r.tenant_id IS NULL AND r.slug=CASE u.role WHEN 'owner' THEN 'owner' WHEN 'staff' THEN 'staff' ELSE 'owner' END;
INSERT IGNORE INTO schema_migrations(migration) VALUES ('001_saas_core.sql');

--  Demo data
-- ============================================================================

INSERT INTO `plans` (`id`, `slug`, `name`, `description`, `monthly_price`, `yearly_price`, `features`, `sort_order`) VALUES
(1, 'basic', 'پایه', 'برای شروع و ساخت منوی دیجیتال بدون هزینه.', 0, 0,
 JSON_ARRAY('یک منوی دیجیتال', 'QR اختصاصی', 'ویرایش نامحدود محصول'), 1),
(2, 'pro', 'حرفه‌ای', 'برای کافه و رستورانی که می‌خواهد مشتری را نگه دارد.', 290000, 2900000,
 JSON_ARRAY('همه‌ی امکانات پایه', 'باشگاه مشتریان و امتیاز', 'سفارش‌گیری و پنل سفارش', 'گزارش فروش و مشتری'), 2),
(3, 'business', 'کسب‌وکار', 'برای چند شعبه و رشد جدی از طریق تبلیغات.', 590000, 5900000,
 JSON_ARRAY('همه‌ی امکانات حرفه‌ای', 'تبلیغات در اپ سراغ', 'چند شعبه و چند منو', 'گزارش پیشرفته و خروجی', 'پشتیبانی اولویت‌دار'), 3);

UPDATE `plans` SET `product_id` = (SELECT `id` FROM `saas_products` WHERE `slug` = 'menuchi-core' LIMIT 1);

INSERT INTO `tenants` (`id`, `name`, `slug`, `category`, `description`, `phone`, `address`, `status`, `plan_id`, `trial_ends_at`) VALUES
(1, 'کافه منوچی', 'cafe-monochi', 'cafe',
 'کافه‌ای کوچک با قهوه‌ی تازه، دسر خانگی و منوی دیجیتال منوچی.',
 '021-88776655', 'تهران، خیابان ولیعصر، پلاک ۱۲۰', 'active', 2, NULL);

UPDATE `tenants` t JOIN `industries` i ON i.slug = CASE t.category WHEN 'dessert' THEN 'bakery' ELSE t.category END SET t.industry_id = i.id WHERE t.industry_id IS NULL;

-- Demo passwords (change them after the first login):
--   admin@monochi.ir  Admin@1404   (super admin)
--   owner@monochi.ir  Owner@1404   (business owner)
--   staff@monochi.ir  Staff@1404   (staff, limited permissions)
INSERT INTO `users` (`id`, `tenant_id`, `name`, `email`, `phone`, `password_hash`, `role`, `status`, `must_change_password`, `email_verified_at`) VALUES
(1, NULL, 'مدیر پلتفرم', 'admin@monochi.ir', '09120000001',
 '$2y$12$ilTekJKY9l4JJ8SyBXUzXeMAZlMzxCjA.JUIukbodyR/IDYle.3u.', 'super_admin', 'active', 1, NOW()),
(2, 1, 'امیر جعفری', 'owner@monochi.ir', '09120000002',
 '$2y$12$E.Kv5aXYy5jSRwGdz9f/QuHQbjML0bU1m5QrKEbHvRR6MtT2vRAla', 'owner', 'active', 1, NOW()),
(3, 1, 'کارمند کافه', 'staff@monochi.ir', '09120000003',
 '$2y$12$Lw09cLoESJ2B/LTEs88IF.OdDefYOrgxcoRgsECuC/ifid4HrDWHu', 'staff', 'active', 1, NOW());

INSERT IGNORE INTO `tenant_memberships` (`tenant_id`, `user_id`, `status`, `joined_at`) SELECT `tenant_id`, `id`, 'active', `created_at` FROM `users` WHERE `tenant_id` IS NOT NULL;
INSERT IGNORE INTO `membership_roles` (`membership_id`, `role_id`) SELECT tm.id, r.id FROM `tenant_memberships` tm JOIN `users` u ON u.id=tm.user_id JOIN `roles` r ON r.tenant_id IS NULL AND r.slug=CASE u.role WHEN 'owner' THEN 'owner' WHEN 'staff' THEN 'staff' ELSE 'owner' END;

INSERT INTO `menus` (`id`, `tenant_id`, `name`, `is_default`, `is_published`, `qr_token`) VALUES
(1, 1, 'منوی اصلی', 1, 1, 'a1b2c3d4e5f60718293a4b5c6d7e8f90');

INSERT INTO `categories` (`id`, `tenant_id`, `menu_id`, `name`, `description`, `sort_order`) VALUES
(1, 1, 1, 'قهوه', 'قهوه‌های تازه‌دم‌شده با دانه‌ی رست اختصاصی', 1),
(2, 1, 1, 'نوشیدنی سرد', 'برای روزهای گرم', 2),
(3, 1, 1, 'دسر', 'دسرهای خانگی روز', 3),
(4, 1, 1, 'صبحانه', 'تا ساعت ۱۱ صبح', 4);

INSERT INTO `products` (`id`, `tenant_id`, `category_id`, `name`, `description`, `price`, `compare_at_price`, `is_available`, `is_featured`, `calories`, `allergens`, `sort_order`) VALUES
(1, 1, 1, 'لاته کاراملی', 'اسپرسو، شیر و سس کارامل خانگی', 125000, 140000, 1, 1, 210, 'شیر', 1),
(2, 1, 1, 'اسپرسو دوبل', 'دو شات اسپرسو با کرما پررنگ', 85000, NULL, 1, 0, 5, '', 2),
(3, 1, 1, 'کاپوچینو', 'اسپرسو، شیر بخارپز و فوم غلیظ', 110000, NULL, 1, 0, 150, 'شیر', 3),
(4, 1, 2, 'آیس لاته', 'شیر سرد، اسپرسو و یخ', 130000, NULL, 1, 0, 180, 'شیر', 1),
(5, 1, 2, 'لیموناد نعناع', 'لیموی تازه، نعناع و سودا', 95000, NULL, 1, 0, 90, '', 2),
(6, 1, 3, 'چیزکیک روز', 'چیزکیک نیویورکی با سس تمشک', 150000, NULL, 1, 1, 380, 'شیر، تخم‌مرغ، گلوتن', 1),
(7, 1, 3, 'براونی شکلات', 'براونی گرم با مغز شکلات تلخ', 120000, NULL, 1, 0, 420, 'گلوتن، تخم‌مرغ', 2),
(8, 1, 4, 'املت قارچ', 'تخم‌مرغ، قارچ، پنیر و نان تست', 165000, NULL, 1, 0, 320, 'تخم‌مرغ، گلوتن، شیر', 1);

INSERT INTO `dining_tables` (`id`, `tenant_id`, `label`, `qr_token`, `is_active`) VALUES
(1, 1, 'میز ۱', '11112222333344445555666677778888', 1),
(2, 1, 'میز ۲', '99990000aaaabbbbccccddddeeeeffff', 1),
(3, 1, 'میز ۳', '12341234123412341234123412341234', 1),
(4, 1, 'میز ۴', 'abcdabcdabcdabcdabcdabcdabcdabcd', 1);

INSERT INTO `customers` (`id`, `tenant_id`, `phone`, `name`, `email`, `birthday`, `points_balance`, `total_spent`, `visits`, `last_visit_at`) VALUES
(1, 1, '09121234567', 'سارا محمدی', 'sara@example.com', '1996-04-12', 77, 550000, 3, NOW() - INTERVAL 2 DAY),
(2, 1, '09351112233', 'امیر رضایی', NULL, NULL, 120, 1250000, 6, NOW() - INTERVAL 9 DAY),
(3, 1, '09190001122', 'نگار کریمی', NULL, NULL, 0, 0, 0, NULL);

INSERT INTO `orders` (`id`, `tenant_id`, `menu_id`, `table_id`, `customer_id`, `code`, `type`, `status`, `subtotal`, `discount`, `total`, `points_earned`, `note`, `placed_at`, `completed_at`) VALUES
(1, 1, 1, 1, 1, 'MN-8F3K2Q1A', 'dine_in', 'completed', 275000, 0, 275000, 27, 'بدون شکر', NOW() - INTERVAL 2 DAY, NOW() - INTERVAL 2 DAY),
(2, 1, 1, 2, 2, 'MN-7B2L9Z4C', 'takeaway', 'preparing', 130000, 0, 130000, 0, '', NOW() - INTERVAL 25 MINUTE, NULL);

INSERT INTO `order_items` (`order_id`, `product_id`, `name`, `unit_price`, `quantity`, `total`) VALUES
(1, 1, 'لاته کاراملی', 125000, 1, 125000),
(1, 6, 'چیزکیک روز', 150000, 1, 150000),
(2, 4, 'آیس لاته', 130000, 1, 130000);

INSERT INTO `loyalty_transactions` (`tenant_id`, `customer_id`, `order_id`, `points`, `reason`, `balance_after`, `note`, `created_by`) VALUES
(1, 1, NULL, 50, 'signup', 50, 'هدیه‌ی خوش‌آمدگویی', NULL),
(1, 1, 1, 27, 'purchase', 77, 'امتیاز خرید سفارش MN-8F3K2Q1A', 2),
(1, 2, NULL, 50, 'signup', 50, 'هدیه‌ی خوش‌آمدگویی', NULL),
(1, 2, NULL, 70, 'adjustment', 120, 'امتیاز انتقالی از باشگاه قبلی', 2);

INSERT INTO `rewards` (`id`, `tenant_id`, `title`, `description`, `points_cost`, `stock`, `is_active`) VALUES
(1, 1, 'یک قهوه مهمان ما', 'هر قهوه‌ی سرد یا گرم از منو', 100, 50, 1),
(2, 1, '۱۵٪ تخفیف دسر', 'روی یکی از دسرهای روز', 60, NULL, 1),
(3, 1, '۵۰ هزار تومان اعتبار', 'اعتبار خرید برای سفارش بعدی', 250, 20, 1);

INSERT INTO `ad_campaigns` (`id`, `tenant_id`, `title`, `description`, `cta_url`, `placement`, `budget`, `spent`, `starts_at`, `ends_at`, `status`, `impressions`, `clicks`) VALUES
(1, 1, 'صبحانه تا ساعت ۱۱', 'املت قارچ و قهوه‌ی تازه، هر روز تا ۱۱ صبح.', 'https://monochi.ir/menu/cafe-monochi', 'app_home', 5000000, 1240000, NOW() - INTERVAL 5 DAY, NOW() + INTERVAL 25 DAY, 'active', 18420, 642),
(2, 1, 'دسر روز، نصف قیمت', 'هر روز یک دسر متفاوت با ۵۰٪ تخفیف.', NULL, 'app_nearby', 2000000, 0, NOW() + INTERVAL 3 DAY, NOW() + INTERVAL 18 DAY, 'draft', 0, 0);

INSERT INTO `ad_events` (`campaign_id`, `type`, `ip_hash`, `created_at`) VALUES
(1, 'impression', REPEAT('a', 64), NOW() - INTERVAL 2 HOUR),
(1, 'impression', REPEAT('b', 64), NOW() - INTERVAL 90 MINUTE),
(1, 'click', REPEAT('b', 64), NOW() - INTERVAL 89 MINUTE);

INSERT INTO `contact_messages` (`name`, `contact`, `subject`, `message`, `ip_hash`, `status`) VALUES
('مریم احمدی', 'maryam@example.com', 'همکاری', 'سلام، برای راه‌اندازی منوی کافه‌مان راهنمایی می‌خواهم.', REPEAT('c', 64), 'new');

INSERT INTO `subscriptions` (`id`, `tenant_id`, `plan_id`, `billing`, `price`, `starts_at`, `ends_at`, `status`) VALUES
(1, 1, 2, 'monthly', 290000, CURDATE() - INTERVAL 10 DAY, CURDATE() + INTERVAL 20 DAY, 'active');

UPDATE `subscriptions` s JOIN `plans` p ON p.id = s.plan_id SET s.product_id = p.product_id WHERE s.product_id IS NULL;

INSERT INTO `payments` (`tenant_id`, `subscription_id`, `amount`, `gateway`, `reference`, `status`, `paid_at`, `meta`) VALUES
(1, 1, 290000, 'manual', 'DEMO-1001', 'paid', NOW() - INTERVAL 10 DAY, JSON_OBJECT('note', 'پرداخت آزمایشی'));

INSERT INTO `settings` (`key`, `value`) VALUES
('site_name', 'منوچی'),
('support_email', 'hello@monochi.ir'),
('support_phone', '021-88776655'),
('loyalty_points_per_10000', '1'),
('max_open_orders_per_table', '5'),
('ads_enabled', '1');

SET FOREIGN_KEY_CHECKS = 1;


-- Phase 4 canonical schema and module seeds (kept in sync with 003_industry_products.sql).
-- Phase 4: first operational industry modules and shared inventory ledger.
-- Additive and tenant/product scoped. No destructive DDL or live-data rewrite.

CREATE TABLE IF NOT EXISTS inventory_items (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id INT UNSIGNED NOT NULL,
    product_id INT UNSIGNED NOT NULL,
    branch_id INT UNSIGNED NOT NULL DEFAULT 0,
    sku VARCHAR(80) NOT NULL,
    name VARCHAR(160) NOT NULL,
    unit VARCHAR(24) NOT NULL DEFAULT 'unit',
    quantity_on_hand DECIMAL(14,3) NOT NULL DEFAULT 0,
    reorder_level DECIMAL(14,3) NOT NULL DEFAULT 0,
    unit_cost DECIMAL(14,2) NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_inventory_item_sku (tenant_id, product_id, branch_id, sku),
    KEY idx_inventory_items_scope (tenant_id, product_id, branch_id, is_active),
    CONSTRAINT fk_inventory_items_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
    CONSTRAINT fk_inventory_items_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
    CONSTRAINT fk_inventory_items_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS inventory_movements (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id INT UNSIGNED NOT NULL,
    product_id INT UNSIGNED NOT NULL,
    branch_id INT UNSIGNED NOT NULL DEFAULT 0,
    item_id BIGINT UNSIGNED NOT NULL,
    movement_type ENUM('purchase','sale','consumption','return','adjustment','transfer_out','transfer_in','waste','purchase_return','production') NOT NULL,
    quantity_delta DECIMAL(14,3) NOT NULL,
    unit_cost DECIMAL(14,2) NOT NULL DEFAULT 0,
    reference_type VARCHAR(40) NULL,
    reference_id BIGINT UNSIGNED NULL,
    note VARCHAR(255) NOT NULL DEFAULT '',
    actor_user_id INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_inventory_movements_scope_time (tenant_id, product_id, branch_id, created_at),
    KEY idx_inventory_movements_item_time (item_id, created_at),
    KEY idx_inventory_movements_reference (reference_type, reference_id),
    CONSTRAINT fk_inventory_movements_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
    CONSTRAINT fk_inventory_movements_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
    CONSTRAINT fk_inventory_movements_item FOREIGN KEY (item_id) REFERENCES inventory_items(id) ON DELETE CASCADE,
    CONSTRAINT fk_inventory_movements_actor FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hospitality_kitchen_tickets (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id INT UNSIGNED NOT NULL,
    product_id INT UNSIGNED NOT NULL,
    branch_id INT UNSIGNED NOT NULL DEFAULT 0,
    order_id BIGINT UNSIGNED NOT NULL,
    station VARCHAR(60) NOT NULL DEFAULT 'main',
    status ENUM('queued','preparing','ready','served','canceled') NOT NULL DEFAULT 'queued',
    priority TINYINT UNSIGNED NOT NULL DEFAULT 0,
    queued_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    started_at DATETIME NULL,
    ready_at DATETIME NULL,
    served_at DATETIME NULL,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_hospitality_ticket_order (tenant_id, product_id, order_id),
    KEY idx_hospitality_ticket_queue (tenant_id, product_id, branch_id, status, priority, queued_at),
    CONSTRAINT fk_hospitality_ticket_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
    CONSTRAINT fk_hospitality_ticket_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
    CONSTRAINT fk_hospitality_ticket_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
    CONSTRAINT fk_hospitality_ticket_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hospitality_kitchen_ticket_events (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    ticket_id BIGINT UNSIGNED NOT NULL,
    from_status VARCHAR(20) NULL,
    to_status VARCHAR(20) NOT NULL,
    note VARCHAR(255) NOT NULL DEFAULT '',
    actor_user_id INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_kitchen_ticket_events_ticket (ticket_id, created_at),
    CONSTRAINT fk_kitchen_ticket_events_ticket FOREIGN KEY (ticket_id) REFERENCES hospitality_kitchen_tickets(id) ON DELETE CASCADE,
    CONSTRAINT fk_kitchen_ticket_events_actor FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS salon_services (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id INT UNSIGNED NOT NULL,
    product_id INT UNSIGNED NOT NULL,
    branch_id INT UNSIGNED NOT NULL DEFAULT 0,
    code VARCHAR(60) NOT NULL,
    name VARCHAR(160) NOT NULL,
    duration_minutes SMALLINT UNSIGNED NOT NULL,
    price BIGINT UNSIGNED NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_salon_service_code (tenant_id, product_id, branch_id, code),
    KEY idx_salon_services_scope (tenant_id, product_id, branch_id, is_active),
    CONSTRAINT fk_salon_services_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
    CONSTRAINT fk_salon_services_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
    CONSTRAINT fk_salon_services_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS salon_staff (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id INT UNSIGNED NOT NULL,
    product_id INT UNSIGNED NOT NULL,
    branch_id INT UNSIGNED NOT NULL DEFAULT 0,
    user_id INT UNSIGNED NULL,
    display_name VARCHAR(120) NOT NULL,
    commission_percent DECIMAL(5,2) NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_salon_staff_scope (tenant_id, product_id, branch_id, is_active),
    KEY idx_salon_staff_user (tenant_id, user_id),
    CONSTRAINT fk_salon_staff_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
    CONSTRAINT fk_salon_staff_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
    CONSTRAINT fk_salon_staff_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS salon_appointments (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id INT UNSIGNED NOT NULL,
    product_id INT UNSIGNED NOT NULL,
    branch_id INT UNSIGNED NOT NULL DEFAULT 0,
    service_id BIGINT UNSIGNED NOT NULL,
    staff_id BIGINT UNSIGNED NOT NULL,
    customer_name VARCHAR(120) NOT NULL,
    customer_phone VARCHAR(20) NOT NULL DEFAULT '',
    starts_at DATETIME NOT NULL,
    ends_at DATETIME NOT NULL,
    status ENUM('pending','confirmed','completed','canceled','no_show') NOT NULL DEFAULT 'confirmed',
    price_snapshot BIGINT UNSIGNED NOT NULL DEFAULT 0,
    commission_percent_snapshot DECIMAL(5,2) NOT NULL DEFAULT 0,
    note VARCHAR(500) NOT NULL DEFAULT '',
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_salon_appointments_calendar (tenant_id, product_id, branch_id, starts_at, ends_at),
    KEY idx_salon_appointments_staff (tenant_id, product_id, staff_id, starts_at, ends_at, status),
    CONSTRAINT fk_salon_appointments_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
    CONSTRAINT fk_salon_appointments_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
    CONSTRAINT fk_salon_appointments_service FOREIGN KEY (service_id) REFERENCES salon_services(id) ON DELETE RESTRICT,
    CONSTRAINT fk_salon_appointments_staff FOREIGN KEY (staff_id) REFERENCES salon_staff(id) ON DELETE RESTRICT,
    CONSTRAINT fk_salon_appointments_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS salon_commissions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id INT UNSIGNED NOT NULL,
    product_id INT UNSIGNED NOT NULL,
    appointment_id BIGINT UNSIGNED NOT NULL,
    staff_id BIGINT UNSIGNED NOT NULL,
    gross_amount BIGINT UNSIGNED NOT NULL,
    commission_percent DECIMAL(5,2) NOT NULL,
    commission_amount BIGINT UNSIGNED NOT NULL,
    status ENUM('pending','approved','paid','void') NOT NULL DEFAULT 'pending',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_salon_commission_appointment (appointment_id),
    KEY idx_salon_commissions_scope (tenant_id, product_id, staff_id, status, created_at),
    CONSTRAINT fk_salon_commissions_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
    CONSTRAINT fk_salon_commissions_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
    CONSTRAINT fk_salon_commissions_appointment FOREIGN KEY (appointment_id) REFERENCES salon_appointments(id) ON DELETE CASCADE,
    CONSTRAINT fk_salon_commissions_staff FOREIGN KEY (staff_id) REFERENCES salon_staff(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS education_students (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id INT UNSIGNED NOT NULL,
    product_id INT UNSIGNED NOT NULL,
    branch_id INT UNSIGNED NOT NULL DEFAULT 0,
    student_code VARCHAR(60) NULL,
    full_name VARCHAR(160) NOT NULL,
    phone VARCHAR(20) NOT NULL DEFAULT '',
    email VARCHAR(190) NULL,
    status ENUM('active','inactive','archived') NOT NULL DEFAULT 'active',
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_education_student_code (tenant_id, product_id, student_code),
    KEY idx_education_students_scope (tenant_id, product_id, branch_id, status),
    KEY idx_education_students_phone (tenant_id, product_id, phone),
    CONSTRAINT fk_education_students_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
    CONSTRAINT fk_education_students_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
    CONSTRAINT fk_education_students_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS education_courses (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id INT UNSIGNED NOT NULL,
    product_id INT UNSIGNED NOT NULL,
    code VARCHAR(60) NOT NULL,
    title VARCHAR(160) NOT NULL,
    description VARCHAR(1000) NOT NULL DEFAULT '',
    duration_weeks SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    price BIGINT UNSIGNED NOT NULL DEFAULT 0,
    status ENUM('draft','published','archived') NOT NULL DEFAULT 'draft',
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_education_course_code (tenant_id, product_id, code),
    KEY idx_education_courses_scope (tenant_id, product_id, status),
    CONSTRAINT fk_education_courses_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
    CONSTRAINT fk_education_courses_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
    CONSTRAINT fk_education_courses_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS education_classes (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id INT UNSIGNED NOT NULL,
    product_id INT UNSIGNED NOT NULL,
    branch_id INT UNSIGNED NOT NULL DEFAULT 0,
    course_id BIGINT UNSIGNED NOT NULL,
    title VARCHAR(160) NOT NULL,
    instructor_name VARCHAR(120) NOT NULL DEFAULT '',
    starts_at DATETIME NOT NULL,
    ends_at DATETIME NOT NULL,
    capacity SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    status ENUM('planned','open','in_progress','completed','canceled') NOT NULL DEFAULT 'planned',
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_education_classes_scope (tenant_id, product_id, branch_id, starts_at, status),
    CONSTRAINT fk_education_classes_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
    CONSTRAINT fk_education_classes_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
    CONSTRAINT fk_education_classes_course FOREIGN KEY (course_id) REFERENCES education_courses(id) ON DELETE RESTRICT,
    CONSTRAINT fk_education_classes_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS education_enrollments (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id INT UNSIGNED NOT NULL,
    product_id INT UNSIGNED NOT NULL,
    class_id BIGINT UNSIGNED NOT NULL,
    student_id BIGINT UNSIGNED NOT NULL,
    status ENUM('active','completed','canceled') NOT NULL DEFAULT 'active',
    enrolled_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_education_enrollment (class_id, student_id),
    KEY idx_education_enrollments_scope (tenant_id, product_id, class_id, status),
    CONSTRAINT fk_education_enrollments_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
    CONSTRAINT fk_education_enrollments_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
    CONSTRAINT fk_education_enrollments_class FOREIGN KEY (class_id) REFERENCES education_classes(id) ON DELETE CASCADE,
    CONSTRAINT fk_education_enrollments_student FOREIGN KEY (student_id) REFERENCES education_students(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS education_attendance (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id INT UNSIGNED NOT NULL,
    product_id INT UNSIGNED NOT NULL,
    class_id BIGINT UNSIGNED NOT NULL,
    student_id BIGINT UNSIGNED NOT NULL,
    session_date DATE NOT NULL,
    status ENUM('present','absent','late','excused') NOT NULL,
    note VARCHAR(255) NOT NULL DEFAULT '',
    recorded_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_education_attendance_session (class_id, student_id, session_date),
    KEY idx_education_attendance_scope (tenant_id, product_id, class_id, session_date),
    CONSTRAINT fk_education_attendance_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
    CONSTRAINT fk_education_attendance_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
    CONSTRAINT fk_education_attendance_class FOREIGN KEY (class_id) REFERENCES education_classes(id) ON DELETE CASCADE,
    CONSTRAINT fk_education_attendance_student FOREIGN KEY (student_id) REFERENCES education_students(id) ON DELETE CASCADE,
    CONSTRAINT fk_education_attendance_recorder FOREIGN KEY (recorded_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Register the first executable vertical slices. Products remain in development
-- until product acceptance and the Dashboard Engine are complete.
INSERT IGNORE INTO features(feature_key,name,value_type) VALUES
('inventory.enabled','Inventory ledger','boolean'),
('restaurant.operations.enabled','Restaurant operations','boolean'),
('cafe.operations.enabled','Cafe operations','boolean'),
('salon.operations.enabled','Salon operations','boolean'),
('education.operations.enabled','Education operations','boolean');

INSERT IGNORE INTO modules(slug,name,version,status,manifest_json) VALUES
('inventory-ledger','دفتر موجودی مشترک','1.0.0','development','{"schema_version":1,"type":"shared","core_constraint":"*","industries":["restaurant","cafe","apparel","pet-shop","bakery","florist","auto-repair","hotel"],"permissions":["inventory.view","inventory.manage"],"entitlements":["inventory.enabled"],"dependencies":[],"capabilities":[],"data":{"tables":["inventory_items","inventory_movements"],"tenant_scoped":true,"branch_scoped":true,"sensitive":false}}'),
('restaurant-operations','عملیات رستوران','1.0.0','development','{"schema_version":1,"type":"industry","core_constraint":"*","industries":["restaurant"],"permissions":["tables.view","tables.manage","hospitality.kitchen.view","hospitality.kitchen.manage"],"entitlements":["restaurant.operations.enabled"],"dependencies":[],"capabilities":[{"industry":"restaurant","key":"restaurant.orders","mode":"provides"},{"industry":"restaurant","key":"restaurant.tables","mode":"provides"},{"industry":"restaurant","key":"restaurant.kitchen","mode":"provides"}],"data":{"tables":["dining_tables","hospitality_kitchen_tickets","hospitality_kitchen_ticket_events"],"tenant_scoped":true,"branch_scoped":true,"sensitive":false}}'),
('cafe-operations','عملیات کافه','1.0.0','development','{"schema_version":1,"type":"industry","core_constraint":"*","industries":["cafe"],"permissions":["cafe.orders.view","cafe.orders.manage"],"entitlements":["cafe.operations.enabled"],"dependencies":[{"module":"inventory-ledger","constraint":"^1.0.0","type":"required"}],"capabilities":[{"industry":"cafe","key":"cafe.orders","mode":"provides"},{"industry":"cafe","key":"cafe.menu","mode":"provides"}],"data":{"tables":[],"tenant_scoped":true,"branch_scoped":true,"sensitive":false}}'),
('salon-operations','عملیات سالن زیبایی','1.0.0','development','{"schema_version":1,"type":"industry","core_constraint":"*","industries":["salon"],"permissions":["salon.services.view","salon.services.manage","salon.staff.view","salon.staff.manage","salon.appointments.view","salon.appointments.manage","salon.commissions.view"],"entitlements":["salon.operations.enabled"],"dependencies":[],"capabilities":[{"industry":"salon","key":"salon.appointments","mode":"provides"},{"industry":"salon","key":"salon.staff","mode":"provides"},{"industry":"salon","key":"salon.commissions","mode":"provides"}],"data":{"tables":["salon_services","salon_staff","salon_appointments","salon_commissions"],"tenant_scoped":true,"branch_scoped":true,"sensitive":false}}'),
('education-operations','عملیات آموزشگاه','1.0.0','development','{"schema_version":1,"type":"industry","core_constraint":"*","industries":["education"],"permissions":["education.students.view","education.students.manage","education.courses.view","education.courses.manage","education.classes.view","education.classes.manage","education.attendance.view","education.attendance.manage"],"entitlements":["education.operations.enabled"],"dependencies":[],"capabilities":[{"industry":"education","key":"education.students","mode":"provides"},{"industry":"education","key":"education.courses","mode":"provides"},{"industry":"education","key":"education.attendance","mode":"provides"}],"data":{"tables":["education_students","education_courses","education_classes","education_enrollments","education_attendance"],"tenant_scoped":true,"branch_scoped":true,"sensitive":false}}');

INSERT IGNORE INTO module_versions(module_id,version,core_constraint,manifest_json,manifest_checksum,status)
SELECT id,version,'*',manifest_json,SHA2(CAST(manifest_json AS CHAR),256),status
FROM modules WHERE slug IN ('inventory-ledger','restaurant-operations','cafe-operations','salon-operations','education-operations');

INSERT IGNORE INTO permissions(slug,name)
SELECT p.slug,p.slug FROM (
    SELECT 'inventory.view' slug UNION ALL SELECT 'inventory.manage'
    UNION ALL SELECT 'hospitality.kitchen.view' UNION ALL SELECT 'hospitality.kitchen.manage'
    UNION ALL SELECT 'tables.view' UNION ALL SELECT 'tables.manage'
    UNION ALL SELECT 'cafe.orders.view' UNION ALL SELECT 'cafe.orders.manage'
    UNION ALL SELECT 'salon.services.view' UNION ALL SELECT 'salon.services.manage'
    UNION ALL SELECT 'salon.staff.view' UNION ALL SELECT 'salon.staff.manage'
    UNION ALL SELECT 'salon.appointments.view' UNION ALL SELECT 'salon.appointments.manage'
    UNION ALL SELECT 'salon.commissions.view'
    UNION ALL SELECT 'education.students.view' UNION ALL SELECT 'education.students.manage'
    UNION ALL SELECT 'education.courses.view' UNION ALL SELECT 'education.courses.manage'
    UNION ALL SELECT 'education.classes.view' UNION ALL SELECT 'education.classes.manage'
    UNION ALL SELECT 'education.attendance.view' UNION ALL SELECT 'education.attendance.manage'
) p;

INSERT IGNORE INTO module_permissions(module_id,permission_id)
SELECT m.id,p.id FROM modules m JOIN permissions p ON
    (m.slug='inventory-ledger' AND p.slug IN ('inventory.view','inventory.manage')) OR
    (m.slug='restaurant-operations' AND p.slug IN ('tables.view','tables.manage','hospitality.kitchen.view','hospitality.kitchen.manage')) OR
    (m.slug='cafe-operations' AND p.slug IN ('cafe.orders.view','cafe.orders.manage')) OR
    (m.slug='salon-operations' AND p.slug LIKE 'salon.%') OR
    (m.slug='education-operations' AND p.slug LIKE 'education.%')
WHERE m.slug IN ('inventory-ledger','restaurant-operations','cafe-operations','salon-operations','education-operations');

-- Owners receive all declared module permissions; managers receive operational access.
INSERT IGNORE INTO role_permissions(role_id,permission_id)
SELECT r.id,p.id FROM roles r JOIN permissions p
WHERE r.tenant_id IS NULL AND r.slug='owner'
  AND p.slug IN (
    'inventory.view','inventory.manage','tables.view','tables.manage','hospitality.kitchen.view','hospitality.kitchen.manage',
    'cafe.orders.view','cafe.orders.manage','salon.services.view','salon.services.manage',
    'salon.staff.view','salon.staff.manage','salon.appointments.view','salon.appointments.manage',
    'salon.commissions.view','education.students.view','education.students.manage',
    'education.courses.view','education.courses.manage','education.classes.view','education.classes.manage',
    'education.attendance.view','education.attendance.manage'
  );
INSERT IGNORE INTO role_permissions(role_id,permission_id)
SELECT r.id,p.id FROM roles r JOIN permissions p
WHERE r.tenant_id IS NULL AND r.slug='manager'
  AND p.slug IN (
    'inventory.view','inventory.manage','tables.view','tables.manage','hospitality.kitchen.view','hospitality.kitchen.manage',
    'cafe.orders.view','cafe.orders.manage','salon.services.view','salon.services.manage',
    'salon.staff.view','salon.staff.manage','salon.appointments.view','salon.appointments.manage',
    'salon.commissions.view','education.students.view','education.students.manage',
    'education.courses.view','education.courses.manage','education.classes.view','education.classes.manage',
    'education.attendance.view','education.attendance.manage'
  );
INSERT IGNORE INTO role_permissions(role_id,permission_id)
SELECT r.id,p.id FROM roles r JOIN permissions p
WHERE r.tenant_id IS NULL AND r.slug='staff'
  AND p.slug IN ('inventory.view','tables.view','hospitality.kitchen.view','cafe.orders.view','salon.services.view',
    'salon.staff.view','salon.appointments.view','salon.commissions.view','education.students.view',
    'education.courses.view','education.classes.view','education.attendance.view');

INSERT IGNORE INTO module_entitlements(module_id,feature_key,is_required)
SELECT m.id,f.feature_key,1 FROM modules m JOIN features f ON
    (m.slug='inventory-ledger' AND f.feature_key='inventory.enabled') OR
    (m.slug='restaurant-operations' AND f.feature_key='restaurant.operations.enabled') OR
    (m.slug='cafe-operations' AND f.feature_key='cafe.operations.enabled') OR
    (m.slug='salon-operations' AND f.feature_key='salon.operations.enabled') OR
    (m.slug='education-operations' AND f.feature_key='education.operations.enabled')
WHERE m.slug IN ('inventory-ledger','restaurant-operations','cafe-operations','salon-operations','education-operations');

INSERT IGNORE INTO module_capabilities(module_id,capability_id,capability_mode)
SELECT m.id,c.id,mc.mode FROM modules m
JOIN (
    SELECT 'restaurant-operations' module_slug,'restaurant' industry_slug,'restaurant.orders' capability_key,'provides' mode
    UNION ALL SELECT 'restaurant-operations','restaurant','restaurant.tables','provides'
    UNION ALL SELECT 'restaurant-operations','restaurant','restaurant.kitchen','provides'
    UNION ALL SELECT 'cafe-operations','cafe','cafe.orders','provides'
    UNION ALL SELECT 'cafe-operations','cafe','cafe.menu','provides'
    UNION ALL SELECT 'salon-operations','salon','salon.appointments','provides'
    UNION ALL SELECT 'salon-operations','salon','salon.staff','provides'
    UNION ALL SELECT 'salon-operations','salon','salon.commissions','provides'
    UNION ALL SELECT 'education-operations','education','education.students','provides'
    UNION ALL SELECT 'education-operations','education','education.courses','provides'
    UNION ALL SELECT 'education-operations','education','education.attendance','provides'
) mc ON mc.module_slug=m.slug
JOIN industries i ON i.slug=mc.industry_slug
JOIN industry_capabilities c ON c.industry_id=i.id AND c.capability_key=mc.capability_key;

INSERT IGNORE INTO industry_modules(industry_id,module_id,requirement,enabled_by_default,sort_order)
SELECT i.id,m.id,'recommended',0,50 FROM industries i JOIN modules m ON
    (i.slug='restaurant' AND m.slug IN ('restaurant-operations','inventory-ledger')) OR
    (i.slug='cafe' AND m.slug IN ('cafe-operations','inventory-ledger')) OR
    (i.slug='salon' AND m.slug='salon-operations') OR
    (i.slug='education' AND m.slug='education-operations');

INSERT IGNORE INTO product_modules(product_id,module_id,is_required,version_constraint,is_enabled,config_json)
SELECT p.id,m.id,
    CASE WHEN m.slug IN ('restaurant-operations','cafe-operations','salon-operations','education-operations') THEN 1 ELSE 0 END,
    '^1.0.0',1,NULL
FROM saas_products p JOIN modules m ON
    (p.slug='restaurant-management' AND m.slug IN ('restaurant-operations','inventory-ledger')) OR
    (p.slug='cafe-management' AND m.slug IN ('cafe-operations','inventory-ledger')) OR
    (p.slug='salon-management' AND m.slug='salon-operations') OR
    (p.slug='education-management' AND m.slug='education-operations');

-- Capabilities become available only when their corresponding service/API slice exists.
UPDATE industry_capabilities SET delivery_status='available'
WHERE (capability_key IN ('restaurant.orders','restaurant.tables','restaurant.kitchen') AND industry_id=(SELECT id FROM industries WHERE slug='restaurant'))
   OR (capability_key IN ('cafe.orders','cafe.menu') AND industry_id=(SELECT id FROM industries WHERE slug='cafe'))
   OR (capability_key IN ('salon.appointments','salon.staff','salon.commissions') AND industry_id=(SELECT id FROM industries WHERE slug='salon'))
   OR (capability_key IN ('education.students','education.courses','education.attendance') AND industry_id=(SELECT id FROM industries WHERE slug='education'));


-- Canonical phase-four branch scope for existing hospitality tables.
-- Existing hospitality records gain an explicit branch scope; legacy rows stay at branch_id=0.
SET @menuchi_ddl = IF(
    (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='dining_tables' AND column_name='branch_id')=0,
    'ALTER TABLE dining_tables ADD COLUMN branch_id INT UNSIGNED NOT NULL DEFAULT 0 AFTER tenant_id',
    'DO 0'
);
PREPARE menuchi_stmt FROM @menuchi_ddl;
EXECUTE menuchi_stmt;
DEALLOCATE PREPARE menuchi_stmt;

SET @menuchi_ddl = IF(
    (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='orders' AND column_name='branch_id')=0,
    'ALTER TABLE orders ADD COLUMN branch_id INT UNSIGNED NOT NULL DEFAULT 0 AFTER tenant_id',
    'DO 0'
);
PREPARE menuchi_stmt FROM @menuchi_ddl;
EXECUTE menuchi_stmt;
DEALLOCATE PREPARE menuchi_stmt;

SET @menuchi_ddl = IF(
    (SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='orders' AND index_name='idx_orders_tenant_branch_status')=0,
    'CREATE INDEX idx_orders_tenant_branch_status ON orders(tenant_id,branch_id,status,placed_at)',
    'DO 0'
);
PREPARE menuchi_stmt FROM @menuchi_ddl;
EXECUTE menuchi_stmt;
DEALLOCATE PREPARE menuchi_stmt;


-- Canonical salon commission branch scope (matches phase-four migration).
SET @menuchi_ddl = IF(
    (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='salon_commissions' AND column_name='branch_id')=0,
    'ALTER TABLE salon_commissions ADD COLUMN branch_id INT UNSIGNED NOT NULL DEFAULT 0 AFTER product_id',
    'DO 0'
);
PREPARE menuchi_stmt FROM @menuchi_ddl;
EXECUTE menuchi_stmt;
DEALLOCATE PREPARE menuchi_stmt;

-- Canonical branch-aware dining table labels.
SET @menuchi_ddl = IF(
    (SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='dining_tables' AND index_name='uq_tables_branch_label')=0,
    'ALTER TABLE dining_tables DROP INDEX uq_tables_label, ADD UNIQUE KEY uq_tables_branch_label(tenant_id,branch_id,label)',
    'DO 0'
);
PREPARE menuchi_stmt FROM @menuchi_ddl;
EXECUTE menuchi_stmt;
DEALLOCATE PREPARE menuchi_stmt;


-- Phase 4 Slice B-F canonical vertical workflows (kept in sync with 004_industry_verticals.sql).
-- Phase 4 Slice B-F: first typed operational workflow for every remaining industry.
-- Administrative-only appointment records for clinic/veterinary; no clinical or medical data is stored.
-- Additive, idempotent and scoped by tenant/product/branch.

CREATE TABLE IF NOT EXISTS gym_memberships (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  code VARCHAR(60) NOT NULL,
  member_name VARCHAR(160) NOT NULL, phone VARCHAR(20) NOT NULL DEFAULT '', plan_name VARCHAR(120) NOT NULL, plan_record_id BIGINT UNSIGNED NULL, starts_at DATE NOT NULL, ends_at DATE NOT NULL, session_limit SMALLINT UNSIGNED NULL, sessions_used SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  status ENUM('active','expired','suspended','canceled') NOT NULL DEFAULT 'active',
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_gym_memberships_code (tenant_id,product_id,branch_id,code),
  KEY idx_gym_memberships_scope (tenant_id,product_id,branch_id,status,created_at),
  CONSTRAINT fk_gym_memberships_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_gym_memberships_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_gym_memberships_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS apparel_variants (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  code VARCHAR(60) NOT NULL,
  product_name VARCHAR(160) NOT NULL, sku VARCHAR(80) NOT NULL, size_label VARCHAR(40) NOT NULL DEFAULT '', color_label VARCHAR(60) NOT NULL DEFAULT '', stock_qty DECIMAL(14,3) NOT NULL DEFAULT 0, unit_price BIGINT UNSIGNED NOT NULL DEFAULT 0,
  status ENUM('active','inactive','discontinued') NOT NULL DEFAULT 'active',
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_apparel_variants_code (tenant_id,product_id,branch_id,code),
  KEY idx_apparel_variants_scope (tenant_id,product_id,branch_id,status,created_at),
  CONSTRAINT fk_apparel_variants_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_apparel_variants_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_apparel_variants_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS real_estate_listings (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  code VARCHAR(60) NOT NULL,
  title VARCHAR(180) NOT NULL, property_type VARCHAR(40) NOT NULL, city VARCHAR(100) NOT NULL, district VARCHAR(100) NOT NULL DEFAULT '', area_sqm DECIMAL(10,2) NULL, bedrooms TINYINT UNSIGNED NULL, asking_price BIGINT UNSIGNED NOT NULL DEFAULT 0,
  status ENUM('draft','active','reserved','sold','rented','archived') NOT NULL DEFAULT 'draft',
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_real_estate_listings_code (tenant_id,product_id,branch_id,code),
  KEY idx_real_estate_listings_scope (tenant_id,product_id,branch_id,status,created_at),
  CONSTRAINT fk_real_estate_listings_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_real_estate_listings_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_real_estate_listings_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS travel_bookings (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  code VARCHAR(60) NOT NULL,
  trip_name VARCHAR(160) NOT NULL, lead_name VARCHAR(160) NOT NULL, contact_phone VARCHAR(20) NOT NULL DEFAULT '', departure_at DATETIME NOT NULL, capacity SMALLINT UNSIGNED NOT NULL, passenger_count SMALLINT UNSIGNED NOT NULL DEFAULT 1, total_price BIGINT UNSIGNED NOT NULL DEFAULT 0,
  status ENUM('pending','confirmed','paid','canceled','completed') NOT NULL DEFAULT 'pending',
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_travel_bookings_code (tenant_id,product_id,branch_id,code),
  KEY idx_travel_bookings_scope (tenant_id,product_id,branch_id,status,created_at),
  CONSTRAINT fk_travel_bookings_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_travel_bookings_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_travel_bookings_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hotel_reservations (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  code VARCHAR(60) NOT NULL,
  room_code VARCHAR(40) NOT NULL, guest_name VARCHAR(160) NOT NULL, starts_at DATETIME NOT NULL, ends_at DATETIME NOT NULL, guest_count SMALLINT UNSIGNED NOT NULL DEFAULT 1, total_price BIGINT UNSIGNED NOT NULL DEFAULT 0,
  status ENUM('pending','confirmed','checked_in','checked_out','canceled','no_show') NOT NULL DEFAULT 'pending',
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_hotel_reservations_code (tenant_id,product_id,branch_id,code),
  KEY idx_hotel_reservations_scope (tenant_id,product_id,branch_id,status,created_at),
  CONSTRAINT fk_hotel_reservations_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_hotel_reservations_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_hotel_reservations_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS auto_repair_work_orders (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  code VARCHAR(60) NOT NULL,
  vehicle_plate VARCHAR(30) NOT NULL, customer_name VARCHAR(160) NOT NULL, contact_phone VARCHAR(20) NOT NULL DEFAULT '', problem_summary VARCHAR(500) NOT NULL, estimated_cost BIGINT UNSIGNED NOT NULL DEFAULT 0, approved_cost BIGINT UNSIGNED NULL,
  status ENUM('received','inspecting','awaiting_approval','approved','in_progress','ready','delivered','canceled') NOT NULL DEFAULT 'received',
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_auto_repair_work_orders_code (tenant_id,product_id,branch_id,code),
  KEY idx_auto_repair_work_orders_scope (tenant_id,product_id,branch_id,status,created_at),
  CONSTRAINT fk_auto_repair_work_orders_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_auto_repair_work_orders_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_auto_repair_work_orders_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS car_wash_queue (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  code VARCHAR(60) NOT NULL,
  vehicle_plate VARCHAR(30) NOT NULL, customer_name VARCHAR(160) NOT NULL DEFAULT '', service_name VARCHAR(120) NOT NULL, package_name VARCHAR(120) NOT NULL DEFAULT '', queued_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, price BIGINT UNSIGNED NOT NULL DEFAULT 0,
  status ENUM('queued','washing','quality_check','ready','completed','canceled') NOT NULL DEFAULT 'queued',
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_car_wash_queue_code (tenant_id,product_id,branch_id,code),
  KEY idx_car_wash_queue_scope (tenant_id,product_id,branch_id,status,created_at),
  CONSTRAINT fk_car_wash_queue_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_car_wash_queue_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_car_wash_queue_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS petshop_catalog_items (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  code VARCHAR(60) NOT NULL,
  sku VARCHAR(80) NOT NULL, item_name VARCHAR(160) NOT NULL, category VARCHAR(100) NOT NULL, species VARCHAR(80) NOT NULL DEFAULT '', stock_qty DECIMAL(14,3) NOT NULL DEFAULT 0, unit_price BIGINT UNSIGNED NOT NULL DEFAULT 0,
  status ENUM('active','inactive','discontinued') NOT NULL DEFAULT 'active',
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_petshop_catalog_items_code (tenant_id,product_id,branch_id,code),
  KEY idx_petshop_catalog_items_scope (tenant_id,product_id,branch_id,status,created_at),
  CONSTRAINT fk_petshop_catalog_items_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_petshop_catalog_items_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_petshop_catalog_items_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS clinic_appointments (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  code VARCHAR(60) NOT NULL,
  provider_name VARCHAR(160) NOT NULL, starts_at DATETIME NOT NULL, duration_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 20, visit_type VARCHAR(80) NOT NULL DEFAULT 'consultation',
  status ENUM('scheduled','confirmed','checked_in','completed','canceled','no_show') NOT NULL DEFAULT 'scheduled',
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_clinic_appointments_code (tenant_id,product_id,branch_id,code),
  KEY idx_clinic_appointments_scope (tenant_id,product_id,branch_id,status,created_at),
  CONSTRAINT fk_clinic_appointments_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_clinic_appointments_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_clinic_appointments_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS veterinary_appointments (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  code VARCHAR(60) NOT NULL,
  provider_name VARCHAR(160) NOT NULL, starts_at DATETIME NOT NULL, duration_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 20, appointment_kind VARCHAR(80) NOT NULL DEFAULT 'visit',
  status ENUM('scheduled','confirmed','checked_in','completed','canceled','no_show') NOT NULL DEFAULT 'scheduled',
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_veterinary_appointments_code (tenant_id,product_id,branch_id,code),
  KEY idx_veterinary_appointments_scope (tenant_id,product_id,branch_id,status,created_at),
  CONSTRAINT fk_veterinary_appointments_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_veterinary_appointments_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_veterinary_appointments_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bakery_custom_orders (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  code VARCHAR(60) NOT NULL,
  customer_name VARCHAR(160) NOT NULL, contact_phone VARCHAR(20) NOT NULL DEFAULT '', product_name VARCHAR(160) NOT NULL, quantity DECIMAL(10,2) NOT NULL DEFAULT 1, delivery_at DATETIME NOT NULL, price BIGINT UNSIGNED NOT NULL DEFAULT 0, design_notes VARCHAR(500) NOT NULL DEFAULT '',
  status ENUM('pending','confirmed','in_production','ready','delivered','canceled') NOT NULL DEFAULT 'pending',
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_bakery_custom_orders_code (tenant_id,product_id,branch_id,code),
  KEY idx_bakery_custom_orders_scope (tenant_id,product_id,branch_id,status,created_at),
  CONSTRAINT fk_bakery_custom_orders_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_bakery_custom_orders_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_bakery_custom_orders_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS florist_orders (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  code VARCHAR(60) NOT NULL,
  customer_name VARCHAR(160) NOT NULL, contact_phone VARCHAR(20) NOT NULL DEFAULT '', occasion VARCHAR(100) NOT NULL, delivery_at DATETIME NOT NULL, message VARCHAR(500) NOT NULL DEFAULT '', price BIGINT UNSIGNED NOT NULL DEFAULT 0,
  status ENUM('pending','confirmed','preparing','ready','out_for_delivery','delivered','canceled') NOT NULL DEFAULT 'pending',
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_florist_orders_code (tenant_id,product_id,branch_id,code),
  KEY idx_florist_orders_scope (tenant_id,product_id,branch_id,status,created_at),
  CONSTRAINT fk_florist_orders_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_florist_orders_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_florist_orders_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS laundry_orders (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  code VARCHAR(60) NOT NULL,
  customer_name VARCHAR(160) NOT NULL, contact_phone VARCHAR(20) NOT NULL DEFAULT '', item_count SMALLINT UNSIGNED NOT NULL, service_type VARCHAR(80) NOT NULL, due_at DATETIME NOT NULL, total_price BIGINT UNSIGNED NOT NULL DEFAULT 0,
  status ENUM('received','sorting','washing','drying','ironing','ready','delivered','canceled') NOT NULL DEFAULT 'received',
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_laundry_orders_code (tenant_id,product_id,branch_id,code),
  KEY idx_laundry_orders_scope (tenant_id,product_id,branch_id,status,created_at),
  CONSTRAINT fk_laundry_orders_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_laundry_orders_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_laundry_orders_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cleaning_requests (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  code VARCHAR(60) NOT NULL,
  customer_name VARCHAR(160) NOT NULL, contact_phone VARCHAR(20) NOT NULL DEFAULT '', service_address VARCHAR(500) NOT NULL, service_type VARCHAR(100) NOT NULL, scheduled_at DATETIME NOT NULL, assigned_staff VARCHAR(160) NOT NULL DEFAULT '',
  status ENUM('requested','scheduled','assigned','in_progress','completed','canceled') NOT NULL DEFAULT 'requested',
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_cleaning_requests_code (tenant_id,product_id,branch_id,code),
  KEY idx_cleaning_requests_scope (tenant_id,product_id,branch_id,status,created_at),
  CONSTRAINT fk_cleaning_requests_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_cleaning_requests_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_cleaning_requests_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS photography_projects (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  code VARCHAR(60) NOT NULL,
  customer_name VARCHAR(160) NOT NULL, contact_phone VARCHAR(20) NOT NULL DEFAULT '', package_name VARCHAR(120) NOT NULL, session_at DATETIME NOT NULL, delivery_due_at DATETIME NULL, price BIGINT UNSIGNED NOT NULL DEFAULT 0,
  status ENUM('inquiry','booked','shooting','editing','review','delivered','archived') NOT NULL DEFAULT 'inquiry',
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_photography_projects_code (tenant_id,product_id,branch_id,code),
  KEY idx_photography_projects_scope (tenant_id,product_id,branch_id,status,created_at),
  CONSTRAINT fk_photography_projects_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_photography_projects_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_photography_projects_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS event_bookings (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  code VARCHAR(60) NOT NULL,
  customer_name VARCHAR(160) NOT NULL, contact_phone VARCHAR(20) NOT NULL DEFAULT '', event_type VARCHAR(100) NOT NULL, space_name VARCHAR(120) NOT NULL, event_at DATETIME NOT NULL, guest_count SMALLINT UNSIGNED NOT NULL, quoted_price BIGINT UNSIGNED NOT NULL DEFAULT 0,
  status ENUM('inquiry','quoted','reserved','confirmed','completed','canceled') NOT NULL DEFAULT 'inquiry',
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_event_bookings_code (tenant_id,product_id,branch_id,code),
  KEY idx_event_bookings_scope (tenant_id,product_id,branch_id,status,created_at),
  CONSTRAINT fk_event_bookings_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_event_bookings_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_event_bookings_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS service_work_orders (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  code VARCHAR(60) NOT NULL,
  customer_name VARCHAR(160) NOT NULL, contact_phone VARCHAR(20) NOT NULL DEFAULT '', service_type VARCHAR(100) NOT NULL, service_location VARCHAR(500) NOT NULL, scheduled_at DATETIME NULL, assigned_technician VARCHAR(160) NOT NULL DEFAULT '', sla_due_at DATETIME NULL,
  status ENUM('requested','scheduled','assigned','in_progress','blocked','completed','canceled') NOT NULL DEFAULT 'requested',
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_service_work_orders_code (tenant_id,product_id,branch_id,code),
  KEY idx_service_work_orders_scope (tenant_id,product_id,branch_id,status,created_at),
  CONSTRAINT fk_service_work_orders_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_service_work_orders_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_service_work_orders_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO features(feature_key,name,value_type) VALUES
('gym.operations.enabled','عضویت باشگاه','boolean'),
('apparel.operations.enabled','تنوع کالای پوشاک','boolean'),
('real-estate.operations.enabled','فایل ملکی','boolean'),
('travel-agency.operations.enabled','رزرو سفر','boolean'),
('hotel.operations.enabled','رزرو اقامت','boolean'),
('auto-repair.operations.enabled','دستورکار تعمیرگاه','boolean'),
('car-wash.operations.enabled','صف کارواش','boolean'),
('pet-shop.operations.enabled','کاتالوگ پت‌شاپ','boolean'),
('clinic.operations.enabled','نوبت اداری کلینیک','boolean'),
('veterinary.operations.enabled','نوبت اداری دامپزشکی','boolean'),
('bakery.operations.enabled','سفارش سفارشی قنادی','boolean'),
('florist.operations.enabled','سفارش گل‌فروشی','boolean'),
('laundry.operations.enabled','پذیرش خشکشویی','boolean'),
('cleaning.operations.enabled','درخواست نظافت','boolean'),
('photography.operations.enabled','پروژه آتلیه','boolean'),
('event-venue.operations.enabled','رزرو تالار و رویداد','boolean'),
('service-company.operations.enabled','دستورکار شرکت خدماتی','boolean');

INSERT IGNORE INTO modules(slug,name,version,status,manifest_json) VALUES
('gym-operations','عضویت باشگاه','1.0.0','development','{"schema_version":1,"type":"industry","core_constraint":"*","industries":["gym"],"permissions":["industry.gym.view","industry.gym.manage"],"entitlements":["gym.operations.enabled"],"dependencies":[],"capabilities":[{"industry":"gym","key":"gym.memberships","mode":"provides"}],"data":{"tables":["gym_memberships"],"tenant_scoped":true,"product_scoped":true,"branch_scoped":true,"sensitive":false}}'),
('apparel-operations','تنوع کالای پوشاک','1.0.0','development','{"schema_version":1,"type":"industry","core_constraint":"*","industries":["apparel"],"permissions":["industry.apparel.view","industry.apparel.manage"],"entitlements":["apparel.operations.enabled"],"dependencies":[],"capabilities":[{"industry":"apparel","key":"apparel.catalog","mode":"provides"}],"data":{"tables":["apparel_variants"],"tenant_scoped":true,"product_scoped":true,"branch_scoped":true,"sensitive":false}}'),
('real-estate-operations','فایل ملکی','1.0.0','development','{"schema_version":1,"type":"industry","core_constraint":"*","industries":["real-estate"],"permissions":["industry.real-estate.view","industry.real-estate.manage"],"entitlements":["real-estate.operations.enabled"],"dependencies":[],"capabilities":[{"industry":"real-estate","key":"real_estate.listings","mode":"provides"}],"data":{"tables":["real_estate_listings"],"tenant_scoped":true,"product_scoped":true,"branch_scoped":true,"sensitive":false}}'),
('travel-agency-operations','رزرو سفر','1.0.0','development','{"schema_version":1,"type":"industry","core_constraint":"*","industries":["travel-agency"],"permissions":["industry.travel-agency.view","industry.travel-agency.manage"],"entitlements":["travel-agency.operations.enabled"],"dependencies":[],"capabilities":[{"industry":"travel-agency","key":"travel.bookings","mode":"provides"}],"data":{"tables":["travel_bookings"],"tenant_scoped":true,"product_scoped":true,"branch_scoped":true,"sensitive":false}}'),
('hotel-operations','رزرو اقامت','1.0.0','development','{"schema_version":1,"type":"industry","core_constraint":"*","industries":["hotel"],"permissions":["industry.hotel.view","industry.hotel.manage"],"entitlements":["hotel.operations.enabled"],"dependencies":[],"capabilities":[{"industry":"hotel","key":"hotel.reservations","mode":"provides"}],"data":{"tables":["hotel_reservations"],"tenant_scoped":true,"product_scoped":true,"branch_scoped":true,"sensitive":false}}'),
('auto-repair-operations','دستورکار تعمیرگاه','1.0.0','development','{"schema_version":1,"type":"industry","core_constraint":"*","industries":["auto-repair"],"permissions":["industry.auto-repair.view","industry.auto-repair.manage"],"entitlements":["auto-repair.operations.enabled"],"dependencies":[],"capabilities":[{"industry":"auto-repair","key":"workshop.work-orders","mode":"provides"}],"data":{"tables":["auto_repair_work_orders"],"tenant_scoped":true,"product_scoped":true,"branch_scoped":true,"sensitive":false}}'),
('car-wash-operations','صف کارواش','1.0.0','development','{"schema_version":1,"type":"industry","core_constraint":"*","industries":["car-wash"],"permissions":["industry.car-wash.view","industry.car-wash.manage"],"entitlements":["car-wash.operations.enabled"],"dependencies":[],"capabilities":[{"industry":"car-wash","key":"carwash.queue","mode":"provides"}],"data":{"tables":["car_wash_queue"],"tenant_scoped":true,"product_scoped":true,"branch_scoped":true,"sensitive":false}}'),
('pet-shop-operations','کاتالوگ پت‌شاپ','1.0.0','development','{"schema_version":1,"type":"industry","core_constraint":"*","industries":["pet-shop"],"permissions":["industry.pet-shop.view","industry.pet-shop.manage"],"entitlements":["pet-shop.operations.enabled"],"dependencies":[],"capabilities":[{"industry":"pet-shop","key":"petshop.catalog","mode":"provides"}],"data":{"tables":["petshop_catalog_items"],"tenant_scoped":true,"product_scoped":true,"branch_scoped":true,"sensitive":false}}'),
('clinic-operations','نوبت اداری کلینیک','1.0.0','development','{"schema_version":1,"type":"industry","core_constraint":"*","industries":["clinic"],"permissions":["industry.clinic.view","industry.clinic.manage"],"entitlements":["clinic.operations.enabled"],"dependencies":[],"capabilities":[{"industry":"clinic","key":"clinic.appointments","mode":"provides"}],"data":{"tables":["clinic_appointments"],"tenant_scoped":true,"product_scoped":true,"branch_scoped":true,"sensitive":false}}'),
('veterinary-operations','نوبت اداری دامپزشکی','1.0.0','development','{"schema_version":1,"type":"industry","core_constraint":"*","industries":["veterinary"],"permissions":["industry.veterinary.view","industry.veterinary.manage"],"entitlements":["veterinary.operations.enabled"],"dependencies":[],"capabilities":[{"industry":"veterinary","key":"veterinary.visits","mode":"provides"}],"data":{"tables":["veterinary_appointments"],"tenant_scoped":true,"product_scoped":true,"branch_scoped":true,"sensitive":false}}'),
('bakery-operations','سفارش سفارشی قنادی','1.0.0','development','{"schema_version":1,"type":"industry","core_constraint":"*","industries":["bakery"],"permissions":["industry.bakery.view","industry.bakery.manage"],"entitlements":["bakery.operations.enabled"],"dependencies":[],"capabilities":[{"industry":"bakery","key":"bakery.custom-orders","mode":"provides"}],"data":{"tables":["bakery_custom_orders"],"tenant_scoped":true,"product_scoped":true,"branch_scoped":true,"sensitive":false}}'),
('florist-operations','سفارش گل‌فروشی','1.0.0','development','{"schema_version":1,"type":"industry","core_constraint":"*","industries":["florist"],"permissions":["industry.florist.view","industry.florist.manage"],"entitlements":["florist.operations.enabled"],"dependencies":[],"capabilities":[{"industry":"florist","key":"florist.orders","mode":"provides"}],"data":{"tables":["florist_orders"],"tenant_scoped":true,"product_scoped":true,"branch_scoped":true,"sensitive":false}}'),
('laundry-operations','پذیرش خشکشویی','1.0.0','development','{"schema_version":1,"type":"industry","core_constraint":"*","industries":["laundry"],"permissions":["industry.laundry.view","industry.laundry.manage"],"entitlements":["laundry.operations.enabled"],"dependencies":[],"capabilities":[{"industry":"laundry","key":"laundry.intake","mode":"provides"}],"data":{"tables":["laundry_orders"],"tenant_scoped":true,"product_scoped":true,"branch_scoped":true,"sensitive":false}}'),
('cleaning-operations','درخواست نظافت','1.0.0','development','{"schema_version":1,"type":"industry","core_constraint":"*","industries":["cleaning"],"permissions":["industry.cleaning.view","industry.cleaning.manage"],"entitlements":["cleaning.operations.enabled"],"dependencies":[],"capabilities":[{"industry":"cleaning","key":"cleaning.requests","mode":"provides"}],"data":{"tables":["cleaning_requests"],"tenant_scoped":true,"product_scoped":true,"branch_scoped":true,"sensitive":false}}'),
('photography-operations','پروژه آتلیه','1.0.0','development','{"schema_version":1,"type":"industry","core_constraint":"*","industries":["photography"],"permissions":["industry.photography.view","industry.photography.manage"],"entitlements":["photography.operations.enabled"],"dependencies":[],"capabilities":[{"industry":"photography","key":"studio.projects","mode":"provides"}],"data":{"tables":["photography_projects"],"tenant_scoped":true,"product_scoped":true,"branch_scoped":true,"sensitive":false}}'),
('event-venue-operations','رزرو تالار و رویداد','1.0.0','development','{"schema_version":1,"type":"industry","core_constraint":"*","industries":["event-venue"],"permissions":["industry.event-venue.view","industry.event-venue.manage"],"entitlements":["event-venue.operations.enabled"],"dependencies":[],"capabilities":[{"industry":"event-venue","key":"events.bookings","mode":"provides"}],"data":{"tables":["event_bookings"],"tenant_scoped":true,"product_scoped":true,"branch_scoped":true,"sensitive":false}}'),
('service-company-operations','دستورکار شرکت خدماتی','1.0.0','development','{"schema_version":1,"type":"industry","core_constraint":"*","industries":["service-company"],"permissions":["industry.service-company.view","industry.service-company.manage"],"entitlements":["service-company.operations.enabled"],"dependencies":[],"capabilities":[{"industry":"service-company","key":"fieldservice.work-orders","mode":"provides"}],"data":{"tables":["service_work_orders"],"tenant_scoped":true,"product_scoped":true,"branch_scoped":true,"sensitive":false}}');

INSERT IGNORE INTO module_versions(module_id,version,core_constraint,manifest_json,manifest_checksum,status)
SELECT id,version,'*',manifest_json,SHA2(CAST(manifest_json AS CHAR),256),status FROM modules WHERE slug IN ('gym-operations','apparel-operations','real-estate-operations','travel-agency-operations','hotel-operations','auto-repair-operations','car-wash-operations','pet-shop-operations','clinic-operations','veterinary-operations','bakery-operations','florist-operations','laundry-operations','cleaning-operations','photography-operations','event-venue-operations','service-company-operations');

INSERT IGNORE INTO permissions(slug,name) VALUES
('industry.gym.view','مشاهده عملیات gym'),
('industry.gym.manage','مدیریت عملیات gym'),
('industry.apparel.view','مشاهده عملیات apparel'),
('industry.apparel.manage','مدیریت عملیات apparel'),
('industry.real-estate.view','مشاهده عملیات real-estate'),
('industry.real-estate.manage','مدیریت عملیات real-estate'),
('industry.travel-agency.view','مشاهده عملیات travel-agency'),
('industry.travel-agency.manage','مدیریت عملیات travel-agency'),
('industry.hotel.view','مشاهده عملیات hotel'),
('industry.hotel.manage','مدیریت عملیات hotel'),
('industry.auto-repair.view','مشاهده عملیات auto-repair'),
('industry.auto-repair.manage','مدیریت عملیات auto-repair'),
('industry.car-wash.view','مشاهده عملیات car-wash'),
('industry.car-wash.manage','مدیریت عملیات car-wash'),
('industry.pet-shop.view','مشاهده عملیات pet-shop'),
('industry.pet-shop.manage','مدیریت عملیات pet-shop'),
('industry.clinic.view','مشاهده عملیات clinic'),
('industry.clinic.manage','مدیریت عملیات clinic'),
('industry.veterinary.view','مشاهده عملیات veterinary'),
('industry.veterinary.manage','مدیریت عملیات veterinary'),
('industry.bakery.view','مشاهده عملیات bakery'),
('industry.bakery.manage','مدیریت عملیات bakery'),
('industry.florist.view','مشاهده عملیات florist'),
('industry.florist.manage','مدیریت عملیات florist'),
('industry.laundry.view','مشاهده عملیات laundry'),
('industry.laundry.manage','مدیریت عملیات laundry'),
('industry.cleaning.view','مشاهده عملیات cleaning'),
('industry.cleaning.manage','مدیریت عملیات cleaning'),
('industry.photography.view','مشاهده عملیات photography'),
('industry.photography.manage','مدیریت عملیات photography'),
('industry.event-venue.view','مشاهده عملیات event-venue'),
('industry.event-venue.manage','مدیریت عملیات event-venue'),
('industry.service-company.view','مشاهده عملیات service-company'),
('industry.service-company.manage','مدیریت عملیات service-company');

INSERT IGNORE INTO module_permissions(module_id,permission_id)
SELECT m.id,p.id FROM modules m JOIN permissions p ON p.slug IN (CONCAT('industry.',REPLACE(m.slug,'-operations',''),'.view'),CONCAT('industry.',REPLACE(m.slug,'-operations',''),'.manage'))
WHERE m.slug IN ('gym-operations','apparel-operations','real-estate-operations','travel-agency-operations','hotel-operations','auto-repair-operations','car-wash-operations','pet-shop-operations','clinic-operations','veterinary-operations','bakery-operations','florist-operations','laundry-operations','cleaning-operations','photography-operations','event-venue-operations','service-company-operations');

INSERT IGNORE INTO role_permissions(role_id,permission_id)
SELECT r.id,p.id FROM roles r JOIN permissions p ON (p.slug LIKE 'industry.%.view' OR p.slug LIKE 'industry.%.manage')
WHERE r.tenant_id IS NULL AND r.slug IN ('owner','manager');
INSERT IGNORE INTO role_permissions(role_id,permission_id)
SELECT r.id,p.id FROM roles r JOIN permissions p ON p.slug LIKE 'industry.%.view'
WHERE r.tenant_id IS NULL AND r.slug='staff';

INSERT IGNORE INTO module_entitlements(module_id,feature_key,is_required)
SELECT m.id,f.feature_key,1 FROM modules m JOIN features f ON f.feature_key=CONCAT(REPLACE(m.slug,'-operations',''),'.operations.enabled')
WHERE m.slug IN ('gym-operations','apparel-operations','real-estate-operations','travel-agency-operations','hotel-operations','auto-repair-operations','car-wash-operations','pet-shop-operations','clinic-operations','veterinary-operations','bakery-operations','florist-operations','laundry-operations','cleaning-operations','photography-operations','event-venue-operations','service-company-operations');

INSERT IGNORE INTO industry_modules(industry_id,module_id,requirement,enabled_by_default,sort_order)
SELECT i.id,m.id,'required',1,10 FROM industries i JOIN modules m ON m.slug=CONCAT(i.slug,'-operations')
WHERE i.slug IN ('gym','apparel','real-estate','travel-agency','hotel','auto-repair','car-wash','pet-shop','clinic','veterinary','bakery','florist','laundry','cleaning','photography','event-venue','service-company');

INSERT IGNORE INTO product_modules(product_id,module_id,is_required,version_constraint,is_enabled,config_json)
SELECT p.id,m.id,1,'^1.0.0',1,NULL FROM saas_products p JOIN modules m ON m.slug=CONCAT((SELECT i.slug FROM industries i WHERE i.id=p.industry_id),'-operations')
WHERE p.slug IN ('gym-management','apparel-management','real-estate-management','travel-agency-management','hotel-management','auto-repair-management','car-wash-management','pet-shop-management','clinic-management','veterinary-management','bakery-management','florist-management','laundry-management','cleaning-management','photography-management','event-venue-management','field-service-management');

INSERT IGNORE INTO module_capabilities(module_id,capability_id,capability_mode)
SELECT m.id,c.id,'provides' FROM modules m JOIN industries i ON i.slug=REPLACE(m.slug,'-operations','')
JOIN industry_capabilities c ON c.industry_id=i.id AND c.capability_key IN ('gym.memberships','apparel.catalog','real_estate.listings','travel.bookings','hotel.reservations','workshop.work-orders','carwash.queue','petshop.catalog','clinic.appointments','veterinary.visits','bakery.custom-orders','florist.orders','laundry.intake','cleaning.requests','studio.projects','events.bookings','fieldservice.work-orders')
WHERE m.slug IN ('gym-operations','apparel-operations','real-estate-operations','travel-agency-operations','hotel-operations','auto-repair-operations','car-wash-operations','pet-shop-operations','clinic-operations','veterinary-operations','bakery-operations','florist-operations','laundry-operations','cleaning-operations','photography-operations','event-venue-operations','service-company-operations');

UPDATE industry_capabilities SET delivery_status='available'
WHERE capability_key IN ('gym.memberships','apparel.catalog','real_estate.listings','travel.bookings','hotel.reservations','workshop.work-orders','carwash.queue','petshop.catalog','clinic.appointments','veterinary.visits','bakery.custom-orders','florist.orders','laundry.intake','cleaning.requests','studio.projects','events.bookings','fieldservice.work-orders');



-- Phase 4.2.1 canonical inventory engine schema (mirrors migration 005).
-- Phase 4.2.1: inventory locations, reservations, procurement and transfers.
-- Additive and safe to retry. Existing stock balances are preserved and assigned
-- to a default warehouse for their exact tenant/product/branch scope.

ALTER TABLE inventory_movements MODIFY movement_type ENUM('purchase','sale','consumption','return','adjustment','transfer_out','transfer_in','waste','purchase_return') NOT NULL;

CREATE TABLE IF NOT EXISTS inventory_warehouses (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  code VARCHAR(40) NOT NULL,
  name VARCHAR(120) NOT NULL,
  is_default TINYINT(1) NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_inventory_warehouse_scope_code (tenant_id,product_id,branch_id,code),
  KEY idx_inventory_warehouse_scope (tenant_id,product_id,branch_id,is_active),
  CONSTRAINT fk_inventory_warehouse_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_inventory_warehouse_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_inventory_warehouse_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @menuchi_ddl = IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='inventory_items' AND column_name='warehouse_id')=0,
  'ALTER TABLE inventory_items ADD COLUMN warehouse_id BIGINT UNSIGNED NULL AFTER branch_id, ADD COLUMN reserved_quantity DECIMAL(14,3) NOT NULL DEFAULT 0 AFTER quantity_on_hand',
  'DO 0'
);
PREPARE menuchi_stmt FROM @menuchi_ddl;
EXECUTE menuchi_stmt;
DEALLOCATE PREPARE menuchi_stmt;

INSERT INTO inventory_warehouses(tenant_id,product_id,branch_id,code,name,is_default,is_active)
SELECT DISTINCT i.tenant_id,i.product_id,i.branch_id,'default','انبار اصلی',1,1
FROM inventory_items i
LEFT JOIN inventory_warehouses w
  ON w.tenant_id=i.tenant_id AND w.product_id=i.product_id AND w.branch_id=i.branch_id AND w.code='default'
WHERE w.id IS NULL;

UPDATE inventory_items i
JOIN inventory_warehouses w
  ON w.tenant_id=i.tenant_id AND w.product_id=i.product_id AND w.branch_id=i.branch_id AND w.code='default'
SET i.warehouse_id=w.id
WHERE i.warehouse_id IS NULL;

SET @menuchi_ddl = IF(
  (SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='inventory_items' AND index_name='idx_inventory_items_warehouse')=0,
  'CREATE INDEX idx_inventory_items_warehouse ON inventory_items(tenant_id,product_id,branch_id,warehouse_id,is_active)',
  'DO 0'
);
PREPARE menuchi_stmt FROM @menuchi_ddl;
EXECUTE menuchi_stmt;
DEALLOCATE PREPARE menuchi_stmt;

CREATE TABLE IF NOT EXISTS inventory_unit_conversions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  item_id BIGINT UNSIGNED NOT NULL,
  from_unit VARCHAR(24) NOT NULL,
  to_unit VARCHAR(24) NOT NULL,
  factor DECIMAL(18,8) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_inventory_unit_conversion (item_id,from_unit,to_unit),
  CONSTRAINT fk_inventory_unit_conversion_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_inventory_unit_conversion_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_inventory_unit_conversion_item FOREIGN KEY (item_id) REFERENCES inventory_items(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS inventory_reservations (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  warehouse_id BIGINT UNSIGNED NOT NULL,
  reference_type VARCHAR(40) NOT NULL,
  reference_id BIGINT UNSIGNED NOT NULL,
  idempotency_key VARCHAR(100) NOT NULL,
  status ENUM('reserved','released','consumed','expired') NOT NULL DEFAULT 'reserved',
  expires_at DATETIME NULL,
  note VARCHAR(255) NOT NULL DEFAULT '',
  actor_user_id INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_inventory_reservation_idempotency (tenant_id,product_id,idempotency_key),
  KEY idx_inventory_reservation_reference (tenant_id,product_id,reference_type,reference_id,status),
  KEY idx_inventory_reservation_expiry (status,expires_at),
  CONSTRAINT fk_inventory_reservation_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_inventory_reservation_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_inventory_reservation_warehouse FOREIGN KEY (warehouse_id) REFERENCES inventory_warehouses(id) ON DELETE RESTRICT,
  CONSTRAINT fk_inventory_reservation_actor FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS inventory_reservation_lines (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  reservation_id BIGINT UNSIGNED NOT NULL,
  item_id BIGINT UNSIGNED NOT NULL,
  quantity DECIMAL(14,3) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_inventory_reservation_item (reservation_id,item_id),
  CONSTRAINT fk_inventory_reservation_line_header FOREIGN KEY (reservation_id) REFERENCES inventory_reservations(id) ON DELETE CASCADE,
  CONSTRAINT fk_inventory_reservation_line_item FOREIGN KEY (item_id) REFERENCES inventory_items(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS inventory_suppliers (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  name VARCHAR(160) NOT NULL,
  phone VARCHAR(30) NOT NULL DEFAULT '',
  email VARCHAR(190) NOT NULL DEFAULT '',
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_inventory_supplier_scope (tenant_id,product_id,is_active,name),
  CONSTRAINT fk_inventory_supplier_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_inventory_supplier_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS inventory_purchase_receipts (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  warehouse_id BIGINT UNSIGNED NOT NULL,
  supplier_id BIGINT UNSIGNED NULL,
  code VARCHAR(60) NOT NULL,
  status ENUM('draft','received','canceled') NOT NULL DEFAULT 'draft',
  received_at DATETIME NULL,
  note VARCHAR(255) NOT NULL DEFAULT '',
  idempotency_key VARCHAR(100) NOT NULL,
  actor_user_id INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_inventory_purchase_code (tenant_id,product_id,branch_id,code),
  UNIQUE KEY uq_inventory_purchase_idempotency (tenant_id,product_id,idempotency_key),
  KEY idx_inventory_purchase_scope (tenant_id,product_id,branch_id,status,created_at),
  CONSTRAINT fk_inventory_purchase_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_inventory_purchase_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_inventory_purchase_warehouse FOREIGN KEY (warehouse_id) REFERENCES inventory_warehouses(id) ON DELETE RESTRICT,
  CONSTRAINT fk_inventory_purchase_supplier FOREIGN KEY (supplier_id) REFERENCES inventory_suppliers(id) ON DELETE SET NULL,
  CONSTRAINT fk_inventory_purchase_actor FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS inventory_purchase_lines (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  receipt_id BIGINT UNSIGNED NOT NULL,
  item_id BIGINT UNSIGNED NOT NULL,
  quantity DECIMAL(14,3) NOT NULL,
  unit_cost DECIMAL(14,2) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_inventory_purchase_line_item (receipt_id,item_id),
  CONSTRAINT fk_inventory_purchase_line_receipt FOREIGN KEY (receipt_id) REFERENCES inventory_purchase_receipts(id) ON DELETE CASCADE,
  CONSTRAINT fk_inventory_purchase_line_item FOREIGN KEY (item_id) REFERENCES inventory_items(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS inventory_transfers (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  from_branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  to_branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  from_warehouse_id BIGINT UNSIGNED NOT NULL,
  to_warehouse_id BIGINT UNSIGNED NOT NULL,
  code VARCHAR(60) NOT NULL,
  status ENUM('draft','shipped','received','canceled') NOT NULL DEFAULT 'draft',
  idempotency_key VARCHAR(100) NOT NULL,
  note VARCHAR(255) NOT NULL DEFAULT '',
  actor_user_id INT UNSIGNED NULL,
  shipped_at DATETIME NULL,
  received_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_inventory_transfer_code (tenant_id,product_id,code),
  UNIQUE KEY uq_inventory_transfer_idempotency (tenant_id,product_id,idempotency_key),
  KEY idx_inventory_transfer_scope (tenant_id,product_id,status,created_at),
  CONSTRAINT fk_inventory_transfer_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_inventory_transfer_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_inventory_transfer_from FOREIGN KEY (from_warehouse_id) REFERENCES inventory_warehouses(id) ON DELETE RESTRICT,
  CONSTRAINT fk_inventory_transfer_to FOREIGN KEY (to_warehouse_id) REFERENCES inventory_warehouses(id) ON DELETE RESTRICT,
  CONSTRAINT fk_inventory_transfer_actor FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS inventory_transfer_lines (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  transfer_id BIGINT UNSIGNED NOT NULL,
  item_id BIGINT UNSIGNED NOT NULL,
  quantity DECIMAL(14,3) NOT NULL,
  unit_cost DECIMAL(14,2) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_inventory_transfer_line_item (transfer_id,item_id),
  CONSTRAINT fk_inventory_transfer_line_header FOREIGN KEY (transfer_id) REFERENCES inventory_transfers(id) ON DELETE CASCADE,
  CONSTRAINT fk_inventory_transfer_line_item FOREIGN KEY (item_id) REFERENCES inventory_items(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Phase 4.2.2 canonical resource and booking engine schema (mirrors migration 006).
-- Phase 4.2.2: shared resources, availability and booking aggregates.
-- Times are business-local DATETIME values for compatibility with current verticals.
-- UTC/timezone migration remains blocked by ADR-004-005.

CREATE TABLE IF NOT EXISTS resources (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  resource_type VARCHAR(40) NOT NULL,
  code VARCHAR(60) NOT NULL,
  name VARCHAR(160) NOT NULL,
  capacity_units SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  availability_mode ENUM('always','scheduled') NOT NULL DEFAULT 'always',
  status ENUM('active','inactive','maintenance') NOT NULL DEFAULT 'active',
  metadata_json JSON NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_resource_scope_code (tenant_id,product_id,branch_id,code),
  KEY idx_resource_scope_type (tenant_id,product_id,branch_id,resource_type,status),
  CONSTRAINT fk_resource_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_resource_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_resource_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS resource_availability_rules (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  resource_id BIGINT UNSIGNED NOT NULL,
  weekday TINYINT UNSIGNED NOT NULL,
  opens_at TIME NOT NULL,
  closes_at TIME NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_resource_weekday_window (resource_id,weekday,opens_at,closes_at),
  CONSTRAINT fk_resource_rule_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_resource_rule_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_resource_rule_resource FOREIGN KEY (resource_id) REFERENCES resources(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS resource_blackouts (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  resource_id BIGINT UNSIGNED NOT NULL,
  starts_at DATETIME NOT NULL,
  ends_at DATETIME NOT NULL,
  reason VARCHAR(255) NOT NULL DEFAULT '',
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_resource_blackout_overlap (resource_id,starts_at,ends_at),
  CONSTRAINT fk_resource_blackout_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_resource_blackout_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_resource_blackout_resource FOREIGN KEY (resource_id) REFERENCES resources(id) ON DELETE CASCADE,
  CONSTRAINT fk_resource_blackout_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bookings (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  code VARCHAR(60) NOT NULL,
  title VARCHAR(180) NOT NULL,
  starts_at DATETIME NOT NULL,
  ends_at DATETIME NOT NULL,
  status ENUM('pending','confirmed','canceled','no_show','completed') NOT NULL DEFAULT 'confirmed',
  idempotency_key VARCHAR(100) NOT NULL,
  note VARCHAR(500) NOT NULL DEFAULT '',
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_booking_code (tenant_id,product_id,branch_id,code),
  UNIQUE KEY uq_booking_idempotency (tenant_id,product_id,idempotency_key),
  KEY idx_booking_scope_time (tenant_id,product_id,branch_id,status,starts_at,ends_at),
  CONSTRAINT fk_booking_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_booking_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_booking_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS booking_resources (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  booking_id BIGINT UNSIGNED NOT NULL,
  resource_id BIGINT UNSIGNED NOT NULL,
  capacity_units SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_booking_resource (booking_id,resource_id),
  KEY idx_booking_resource_resource (resource_id,booking_id),
  CONSTRAINT fk_booking_resource_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_booking_resource_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_booking_resource_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE,
  CONSTRAINT fk_booking_resource_resource FOREIGN KEY (resource_id) REFERENCES resources(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS booking_events (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  booking_id BIGINT UNSIGNED NOT NULL,
  from_status VARCHAR(20) NULL,
  to_status VARCHAR(20) NOT NULL,
  reason VARCHAR(255) NOT NULL DEFAULT '',
  actor_user_id INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_booking_events_history (booking_id,created_at),
  CONSTRAINT fk_booking_event_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_booking_event_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_booking_event_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE,
  CONSTRAINT fk_booking_event_actor FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO features(feature_key,name,value_type) VALUES('resource_booking.enabled','Shared resources and bookings','boolean');
INSERT IGNORE INTO modules(slug,name,version,status,manifest_json) VALUES(
 'resource-booking-engine','موتور منابع و رزرو مشترک','1.0.0','development',
 '{"schema_version":1,"type":"shared","core_constraint":"*","industries":["restaurant","cafe","salon","education","gym","clinic","apparel","real-estate","travel-agency","hotel","auto-repair","car-wash","pet-shop","veterinary","bakery","florist","laundry","cleaning","photography","event-venue","service-company"],"permissions":["resources.view","resources.manage","bookings.view","bookings.manage"],"entitlements":["resource_booking.enabled"],"dependencies":[],"capabilities":[],"data":{"tables":["resources","resource_availability_rules","resource_blackouts","bookings","booking_resources","booking_events"],"tenant_scoped":true,"branch_scoped":true,"sensitive":false}}'
);
INSERT IGNORE INTO module_versions(module_id,version,core_constraint,manifest_json,manifest_checksum,status)
SELECT id,version,'*',manifest_json,SHA2(CAST(manifest_json AS CHAR),256),status FROM modules WHERE slug='resource-booking-engine';
INSERT IGNORE INTO permissions(slug,name) VALUES
('resources.view','مشاهده منابع'),('resources.manage','مدیریت منابع'),
('bookings.view','مشاهده رزروها'),('bookings.manage','مدیریت رزروها');
INSERT IGNORE INTO module_permissions(module_id,permission_id)
SELECT m.id,p.id FROM modules m JOIN permissions p ON p.slug IN ('resources.view','resources.manage','bookings.view','bookings.manage')
WHERE m.slug='resource-booking-engine';
INSERT IGNORE INTO module_entitlements(module_id,feature_key,is_required)
SELECT id,'resource_booking.enabled',0 FROM modules WHERE slug='resource-booking-engine';
INSERT IGNORE INTO product_modules(product_id,module_id,is_required,version_constraint,is_enabled,config_json)
SELECT p.id,m.id,0,'^1.0.0',1,NULL FROM saas_products p
JOIN modules m ON m.slug='resource-booking-engine'
WHERE p.slug<>'menuchi-core';
INSERT IGNORE INTO industry_modules(industry_id,module_id,requirement,enabled_by_default,sort_order)
SELECT i.id,m.id,'recommended',0,80 FROM industries i
JOIN modules m ON m.slug='resource-booking-engine'
WHERE i.slug<>'other';
INSERT IGNORE INTO role_permissions(role_id,permission_id)
SELECT r.id,p.id FROM roles r JOIN permissions p
WHERE r.tenant_id IS NULL AND r.slug IN ('owner','manager')
AND p.slug IN ('resources.view','resources.manage','bookings.view','bookings.manage');
INSERT IGNORE INTO role_permissions(role_id,permission_id)
SELECT r.id,p.id FROM roles r JOIN permissions p
WHERE r.tenant_id IS NULL AND r.slug='staff'
AND p.slug IN ('resources.view','bookings.view');


-- Phase 4.2.4 canonical customer CRM schema (mirrors migration 007).
-- Phase 4.2.4: product-scoped customer profiles and explicit contact consent.
-- No cross-product identity matching or merge is introduced (ADR-004-003 remains open).

CREATE TABLE IF NOT EXISTS customer_profiles (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  display_name VARCHAR(160) NOT NULL,
  phone VARCHAR(24) NOT NULL DEFAULT '',
  email VARCHAR(190) NOT NULL DEFAULT '',
  status ENUM('active','archived') NOT NULL DEFAULT 'active',
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_customer_profile_scope (tenant_id,product_id,branch_id,status,display_name),
  KEY idx_customer_profile_phone (tenant_id,product_id,branch_id,phone),
  KEY idx_customer_profile_email (tenant_id,product_id,branch_id,email),
  CONSTRAINT fk_customer_profile_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_customer_profile_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_customer_profile_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS customer_contact_preferences (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  customer_id BIGINT UNSIGNED NOT NULL,
  channel ENUM('sms','email','whatsapp') NOT NULL,
  purpose ENUM('transactional','marketing') NOT NULL,
  is_allowed TINYINT(1) NOT NULL DEFAULT 0,
  updated_by INT UNSIGNED NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_customer_contact_preference (customer_id,channel,purpose),
  CONSTRAINT fk_customer_preference_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_customer_preference_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_customer_preference_customer FOREIGN KEY (customer_id) REFERENCES customer_profiles(id) ON DELETE CASCADE,
  CONSTRAINT fk_customer_preference_actor FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS customer_consent_events (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  customer_id BIGINT UNSIGNED NOT NULL,
  channel ENUM('sms','email','whatsapp') NOT NULL,
  purpose ENUM('transactional','marketing') NOT NULL,
  action ENUM('granted','revoked') NOT NULL,
  evidence_source VARCHAR(60) NOT NULL DEFAULT 'operator',
  actor_user_id INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_customer_consent_history (customer_id,created_at),
  CONSTRAINT fk_customer_consent_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_customer_consent_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_customer_consent_customer FOREIGN KEY (customer_id) REFERENCES customer_profiles(id) ON DELETE CASCADE,
  CONSTRAINT fk_customer_consent_actor FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @menuchi_ddl = IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='bookings' AND column_name='customer_id')=0,
  'ALTER TABLE bookings ADD COLUMN customer_id BIGINT UNSIGNED NULL AFTER title, ADD KEY idx_bookings_customer (tenant_id,product_id,customer_id)',
  'DO 0'
);
PREPARE menuchi_stmt FROM @menuchi_ddl;
EXECUTE menuchi_stmt;
DEALLOCATE PREPARE menuchi_stmt;

INSERT IGNORE INTO features(feature_key,name,value_type) VALUES('customer_crm.enabled','Customer profiles and CRM','boolean');
INSERT IGNORE INTO modules(slug,name,version,status,manifest_json) VALUES(
 'customer-crm-engine','موتور مشتری و CRM مشترک','1.0.0','development',
 '{"schema_version":1,"type":"shared","core_constraint":"*","industries":["restaurant","cafe","salon","education","gym","clinic","apparel","real-estate","travel-agency","hotel","auto-repair","car-wash","pet-shop","veterinary","bakery","florist","laundry","cleaning","photography","event-venue","service-company"],"permissions":["customers.view","customers.manage"],"entitlements":["customer_crm.enabled"],"dependencies":[],"capabilities":[],"data":{"tables":["customer_profiles","customer_contact_preferences","customer_consent_events"],"tenant_scoped":true,"product_scoped":true,"branch_scoped":true,"cross_product_identity":false,"sensitive":false}}'
);
INSERT IGNORE INTO module_versions(module_id,version,core_constraint,manifest_json,manifest_checksum,status)
SELECT id,version,'*',manifest_json,SHA2(CAST(manifest_json AS CHAR),256),status FROM modules WHERE slug='customer-crm-engine';
INSERT IGNORE INTO permissions(slug,name) VALUES('customers.view','مشاهده مشتریان');
INSERT IGNORE INTO module_permissions(module_id,permission_id)
SELECT m.id,p.id FROM modules m JOIN permissions p ON p.slug IN ('customers.view','customers.manage')
WHERE m.slug='customer-crm-engine';
INSERT IGNORE INTO module_entitlements(module_id,feature_key,is_required)
SELECT id,'customer_crm.enabled',0 FROM modules WHERE slug='customer-crm-engine';
INSERT IGNORE INTO product_modules(product_id,module_id,is_required,version_constraint,is_enabled,config_json)
SELECT p.id,m.id,0,'^1.0.0',1,NULL FROM saas_products p
JOIN modules m ON m.slug='customer-crm-engine'
WHERE p.slug<>'menuchi-core';
INSERT IGNORE INTO industry_modules(industry_id,module_id,requirement,enabled_by_default,sort_order)
SELECT i.id,m.id,'recommended',0,90 FROM industries i
JOIN modules m ON m.slug='customer-crm-engine'
WHERE i.slug<>'other';
INSERT IGNORE INTO role_permissions(role_id,permission_id)
SELECT r.id,p.id FROM roles r JOIN permissions p
WHERE r.tenant_id IS NULL AND r.slug IN ('owner','manager')
AND p.slug IN ('customers.view','customers.manage');
INSERT IGNORE INTO role_permissions(role_id,permission_id)
SELECT r.id,p.id FROM roles r JOIN permissions p
WHERE r.tenant_id IS NULL AND r.slug='staff'
AND p.slug='customers.view';


-- Phase 4.2.5 canonical staff workforce schema (mirrors migration 008).
-- Phase 4.2.5: workforce profiles, skills, shifts and availability-backed assignments.

CREATE TABLE IF NOT EXISTS staff_profiles (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  membership_id BIGINT UNSIGNED NULL,
  user_id INT UNSIGNED NULL,
  resource_id BIGINT UNSIGNED NULL,
  display_name VARCHAR(160) NOT NULL,
  job_title VARCHAR(120) NOT NULL DEFAULT '',
  employment_type ENUM('employee','contractor') NOT NULL DEFAULT 'employee',
  status ENUM('active','inactive') NOT NULL DEFAULT 'active',
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_staff_profile_membership (tenant_id,product_id,membership_id),
  UNIQUE KEY uq_staff_profile_resource (resource_id),
  KEY idx_staff_profile_scope (tenant_id,product_id,branch_id,status,display_name),
  CONSTRAINT fk_staff_profile_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_staff_profile_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_staff_profile_membership FOREIGN KEY (membership_id) REFERENCES tenant_memberships(id) ON DELETE SET NULL,
  CONSTRAINT fk_staff_profile_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_staff_profile_resource FOREIGN KEY (resource_id) REFERENCES resources(id) ON DELETE SET NULL,
  CONSTRAINT fk_staff_profile_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS staff_skills (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  staff_id BIGINT UNSIGNED NOT NULL,
  skill_key VARCHAR(80) NOT NULL,
  proficiency TINYINT UNSIGNED NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_staff_skill (staff_id,skill_key),
  CONSTRAINT fk_staff_skill_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_staff_skill_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_staff_skill_profile FOREIGN KEY (staff_id) REFERENCES staff_profiles(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS staff_shifts (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  staff_id BIGINT UNSIGNED NOT NULL,
  weekday TINYINT UNSIGNED NOT NULL,
  opens_at TIME NOT NULL,
  closes_at TIME NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_staff_shift_window (staff_id,weekday,opens_at,closes_at),
  CONSTRAINT fk_staff_shift_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_staff_shift_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_staff_shift_profile FOREIGN KEY (staff_id) REFERENCES staff_profiles(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS staff_time_off (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  staff_id BIGINT UNSIGNED NOT NULL,
  starts_at DATETIME NOT NULL,
  ends_at DATETIME NOT NULL,
  reason VARCHAR(255) NOT NULL DEFAULT '',
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_staff_time_off_overlap (staff_id,starts_at,ends_at),
  CONSTRAINT fk_staff_time_off_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_staff_time_off_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_staff_time_off_profile FOREIGN KEY (staff_id) REFERENCES staff_profiles(id) ON DELETE CASCADE,
  CONSTRAINT fk_staff_time_off_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS staff_assignments (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  staff_id BIGINT UNSIGNED NOT NULL,
  booking_id BIGINT UNSIGNED NOT NULL,
  reference_type VARCHAR(40) NOT NULL,
  reference_id BIGINT UNSIGNED NOT NULL,
  status ENUM('assigned','completed','canceled') NOT NULL DEFAULT 'assigned',
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_staff_assignment_reference (tenant_id,product_id,reference_type,reference_id,staff_id),
  UNIQUE KEY uq_staff_assignment_booking (booking_id),
  KEY idx_staff_assignment_scope (tenant_id,product_id,branch_id,staff_id,status),
  CONSTRAINT fk_staff_assignment_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_staff_assignment_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_staff_assignment_profile FOREIGN KEY (staff_id) REFERENCES staff_profiles(id) ON DELETE RESTRICT,
  CONSTRAINT fk_staff_assignment_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE RESTRICT,
  CONSTRAINT fk_staff_assignment_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO features(feature_key,name,value_type) VALUES('staff_workforce.enabled','Staff workforce and scheduling','boolean');
INSERT IGNORE INTO modules(slug,name,version,status,manifest_json) VALUES(
 'staff-workforce-engine','موتور نیروی انسانی و تخصیص کار','1.0.0','development',
 '{"schema_version":1,"type":"shared","core_constraint":"*","industries":["restaurant","cafe","salon","education","gym","clinic","apparel","real-estate","travel-agency","hotel","auto-repair","car-wash","pet-shop","veterinary","bakery","florist","laundry","cleaning","photography","event-venue","service-company"],"permissions":["workforce.view","workforce.manage","workforce.assignments.manage"],"entitlements":["staff_workforce.enabled"],"dependencies":[],"capabilities":[],"data":{"tables":["staff_profiles","staff_skills","staff_shifts","staff_time_off","staff_assignments"],"tenant_scoped":true,"product_scoped":true,"branch_scoped":true,"sensitive":false}}'
);
INSERT IGNORE INTO module_versions(module_id,version,core_constraint,manifest_json,manifest_checksum,status)
SELECT id,version,'*',manifest_json,SHA2(CAST(manifest_json AS CHAR),256),status FROM modules WHERE slug='staff-workforce-engine';
INSERT IGNORE INTO permissions(slug,name) VALUES
('workforce.view','مشاهده نیروی انسانی'),('workforce.manage','مدیریت نیروی انسانی'),('workforce.assignments.manage','تخصیص نیروی انسانی');
INSERT IGNORE INTO module_permissions(module_id,permission_id)
SELECT m.id,p.id FROM modules m JOIN permissions p ON p.slug IN ('workforce.view','workforce.manage','workforce.assignments.manage')
WHERE m.slug='staff-workforce-engine';
INSERT IGNORE INTO module_entitlements(module_id,feature_key,is_required)
SELECT id,'staff_workforce.enabled',0 FROM modules WHERE slug='staff-workforce-engine';
INSERT IGNORE INTO product_modules(product_id,module_id,is_required,version_constraint,is_enabled,config_json)
SELECT p.id,m.id,0,'^1.0.0',1,NULL FROM saas_products p
JOIN modules m ON m.slug='staff-workforce-engine'
WHERE p.slug<>'menuchi-core';
INSERT IGNORE INTO industry_modules(industry_id,module_id,requirement,enabled_by_default,sort_order)
SELECT i.id,m.id,'recommended',0,100 FROM industries i
JOIN modules m ON m.slug='staff-workforce-engine'
WHERE i.slug<>'other';
INSERT IGNORE INTO role_permissions(role_id,permission_id)
SELECT r.id,p.id FROM roles r JOIN permissions p
WHERE r.tenant_id IS NULL AND r.slug IN ('owner','manager')
AND p.slug IN ('workforce.view','workforce.manage','workforce.assignments.manage');
INSERT IGNORE INTO role_permissions(role_id,permission_id)
SELECT r.id,p.id FROM roles r JOIN permissions p
WHERE r.tenant_id IS NULL AND r.slug='staff'
AND p.slug IN ('workforce.view','workforce.assignments.manage');


-- Phase 4.2.7 canonical notification outbox schema (mirrors migration 009).
-- Phase 4.2.7: consent-gated notification templates and transactional outbox.
-- Delivery adapters and provider credentials are intentionally not configured here.

CREATE TABLE IF NOT EXISTS notification_templates (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  template_key VARCHAR(80) NOT NULL,
  channel ENUM('sms','email','whatsapp') NOT NULL,
  purpose ENUM('transactional','marketing') NOT NULL,
  locale VARCHAR(12) NOT NULL DEFAULT 'fa-IR',
  subject_template VARCHAR(200) NOT NULL DEFAULT '',
  body_template TEXT NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_notification_template (tenant_id,product_id,template_key,channel,locale),
  KEY idx_notification_template_scope (tenant_id,product_id,is_active,purpose),
  CONSTRAINT fk_notification_template_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_notification_template_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_notification_template_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS notification_outbox (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  customer_id BIGINT UNSIGNED NOT NULL,
  template_id BIGINT UNSIGNED NOT NULL,
  channel ENUM('sms','email','whatsapp') NOT NULL,
  purpose ENUM('transactional','marketing') NOT NULL,
  payload_json JSON NOT NULL,
  rendered_subject VARCHAR(200) NOT NULL DEFAULT '',
  rendered_body TEXT NOT NULL,
  idempotency_key VARCHAR(100) NOT NULL,
  status ENUM('pending','processing','retry','sent','dead') NOT NULL DEFAULT 'pending',
  attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  next_attempt_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  locked_at DATETIME NULL,
  sent_at DATETIME NULL,
  last_error VARCHAR(500) NOT NULL DEFAULT '',
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_notification_outbox_idempotency (tenant_id,product_id,idempotency_key),
  KEY idx_notification_outbox_claim (status,next_attempt_at,id),
  KEY idx_notification_outbox_scope (tenant_id,product_id,branch_id,status,created_at),
  CONSTRAINT fk_notification_outbox_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_notification_outbox_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_notification_outbox_customer FOREIGN KEY (customer_id) REFERENCES customer_profiles(id) ON DELETE RESTRICT,
  CONSTRAINT fk_notification_outbox_template FOREIGN KEY (template_id) REFERENCES notification_templates(id) ON DELETE RESTRICT,
  CONSTRAINT fk_notification_outbox_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS notification_delivery_events (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  notification_id BIGINT UNSIGNED NOT NULL,
  event_type ENUM('claimed','sent','retry_scheduled','dead','consent_blocked') NOT NULL,
  detail VARCHAR(500) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_notification_delivery_history (notification_id,created_at),
  CONSTRAINT fk_notification_delivery_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_notification_delivery_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_notification_delivery_outbox FOREIGN KEY (notification_id) REFERENCES notification_outbox(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO features(feature_key,name,value_type) VALUES('notifications.enabled','Notification queue','boolean');
INSERT IGNORE INTO modules(slug,name,version,status,manifest_json) VALUES(
 'notification-engine','موتور اعلان و صف ارسال مشترک','1.0.0','development',
 '{"schema_version":1,"type":"shared","core_constraint":"*","industries":["restaurant","cafe","salon","education","gym","clinic","apparel","real-estate","travel-agency","hotel","auto-repair","car-wash","pet-shop","veterinary","bakery","florist","laundry","cleaning","photography","event-venue","service-company"],"permissions":["notifications.view","notifications.manage"],"entitlements":["notifications.enabled"],"dependencies":[],"capabilities":[],"data":{"tables":["notification_templates","notification_outbox","notification_delivery_events"],"tenant_scoped":true,"product_scoped":true,"branch_scoped":true,"consent_required":true,"sensitive":false}}'
);
INSERT IGNORE INTO module_versions(module_id,version,core_constraint,manifest_json,manifest_checksum,status)
SELECT id,version,'*',manifest_json,SHA2(CAST(manifest_json AS CHAR),256),status FROM modules WHERE slug='notification-engine';
INSERT IGNORE INTO permissions(slug,name) VALUES('notifications.view','مشاهده اعلان‌ها'),('notifications.manage','مدیریت اعلان‌ها');
INSERT IGNORE INTO module_permissions(module_id,permission_id)
SELECT m.id,p.id FROM modules m JOIN permissions p ON p.slug IN ('notifications.view','notifications.manage')
WHERE m.slug='notification-engine';
INSERT IGNORE INTO module_entitlements(module_id,feature_key,is_required)
SELECT id,'notifications.enabled',0 FROM modules WHERE slug='notification-engine';
INSERT IGNORE INTO product_modules(product_id,module_id,is_required,version_constraint,is_enabled,config_json)
SELECT p.id,m.id,0,'^1.0.0',1,NULL FROM saas_products p
JOIN modules m ON m.slug='notification-engine'
WHERE p.slug<>'menuchi-core';
INSERT IGNORE INTO industry_modules(industry_id,module_id,requirement,enabled_by_default,sort_order)
SELECT i.id,m.id,'recommended',0,110 FROM industries i
JOIN modules m ON m.slug='notification-engine'
WHERE i.slug<>'other';
INSERT IGNORE INTO role_permissions(role_id,permission_id)
SELECT r.id,p.id FROM roles r JOIN permissions p
WHERE r.tenant_id IS NULL AND r.slug IN ('owner','manager')
AND p.slug IN ('notifications.view','notifications.manage');
INSERT IGNORE INTO role_permissions(role_id,permission_id)
SELECT r.id,p.id FROM roles r JOIN permissions p
WHERE r.tenant_id IS NULL AND r.slug='staff'
AND p.slug='notifications.view';


-- Phase 4.2.9 canonical workflow and reporting schema (mirrors migration 010).
-- Phase 4.2.9: immutable workflow history, domain-event outbox and safe operational reporting.

CREATE TABLE IF NOT EXISTS workflow_event_history (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  subject_type VARCHAR(80) NOT NULL,
  subject_id BIGINT UNSIGNED NOT NULL,
  action_key VARCHAR(80) NOT NULL,
  from_state VARCHAR(40) NOT NULL DEFAULT '',
  to_state VARCHAR(40) NOT NULL DEFAULT '',
  reason VARCHAR(500) NOT NULL DEFAULT '',
  metadata_json JSON NULL,
  actor_user_id INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_workflow_history_subject (tenant_id,product_id,branch_id,subject_type,subject_id,created_at),
  KEY idx_workflow_history_scope (tenant_id,product_id,branch_id,created_at),
  CONSTRAINT fk_workflow_history_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_workflow_history_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_workflow_history_actor FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS domain_event_outbox (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  event_key VARCHAR(100) NOT NULL,
  aggregate_type VARCHAR(80) NOT NULL,
  aggregate_id BIGINT UNSIGNED NOT NULL,
  idempotency_key VARCHAR(120) NOT NULL,
  payload_json JSON NOT NULL,
  status ENUM('pending','processing','published','retry','dead') NOT NULL DEFAULT 'pending',
  attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  next_attempt_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  locked_at DATETIME NULL,
  published_at DATETIME NULL,
  last_error VARCHAR(500) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_domain_event_idempotency (tenant_id,product_id,idempotency_key),
  KEY idx_domain_event_claim (status,next_attempt_at,id),
  KEY idx_domain_event_aggregate (tenant_id,product_id,aggregate_type,aggregate_id,created_at),
  CONSTRAINT fk_domain_event_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_domain_event_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS reporting_snapshots (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  metric_key VARCHAR(100) NOT NULL,
  period_start DATETIME NOT NULL,
  period_end DATETIME NOT NULL,
  dimensions_json JSON NULL,
  value_json JSON NOT NULL,
  source_watermark BIGINT UNSIGNED NOT NULL DEFAULT 0,
  generated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_reporting_snapshot (tenant_id,product_id,branch_id,metric_key,period_start,period_end),
  KEY idx_reporting_snapshot_scope (tenant_id,product_id,branch_id,period_end),
  CONSTRAINT fk_reporting_snapshot_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_reporting_snapshot_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO features(feature_key,name,value_type) VALUES('workflow_reporting.enabled','Workflow history and operational reporting','boolean');
INSERT IGNORE INTO modules(slug,name,version,status,manifest_json) VALUES(
 'workflow-reporting-engine','موتور گردش‌کار و گزارش عملیاتی','1.0.0','development',
 '{"schema_version":1,"type":"shared","core_constraint":"*","industries":["restaurant","cafe","salon","education","gym","clinic","apparel","real-estate","travel-agency","hotel","auto-repair","car-wash","pet-shop","veterinary","bakery","florist","laundry","cleaning","photography","event-venue","service-company"],"permissions":["workflow.view","workflow.manage","reports.view"],"entitlements":["workflow_reporting.enabled"],"dependencies":[],"capabilities":[],"data":{"tables":["workflow_event_history","domain_event_outbox","reporting_snapshots"],"tenant_scoped":true,"product_scoped":true,"branch_scoped":true,"reporting_financial_metrics":false,"sensitive":false}}'
);
INSERT IGNORE INTO module_versions(module_id,version,core_constraint,manifest_json,manifest_checksum,status)
SELECT id,version,'*',manifest_json,SHA2(CAST(manifest_json AS CHAR),256),status FROM modules WHERE slug='workflow-reporting-engine';
INSERT IGNORE INTO permissions(slug,name) VALUES('workflow.view','مشاهده تاریخچه گردش‌کار'),('workflow.manage','مدیریت گردش‌کار');
INSERT IGNORE INTO module_permissions(module_id,permission_id)
SELECT m.id,p.id FROM modules m JOIN permissions p ON p.slug IN ('workflow.view','workflow.manage','reports.view')
WHERE m.slug='workflow-reporting-engine';
INSERT IGNORE INTO module_entitlements(module_id,feature_key,is_required)
SELECT id,'workflow_reporting.enabled',0 FROM modules WHERE slug='workflow-reporting-engine';
INSERT IGNORE INTO product_modules(product_id,module_id,is_required,version_constraint,is_enabled,config_json)
SELECT p.id,m.id,0,'^1.0.0',1,NULL FROM saas_products p
JOIN modules m ON m.slug='workflow-reporting-engine'
WHERE p.slug<>'menuchi-core';
INSERT IGNORE INTO industry_modules(industry_id,module_id,requirement,enabled_by_default,sort_order)
SELECT i.id,m.id,'recommended',0,120 FROM industries i
JOIN modules m ON m.slug='workflow-reporting-engine'
WHERE i.slug<>'other';
INSERT IGNORE INTO role_permissions(role_id,permission_id)
SELECT r.id,p.id FROM roles r JOIN permissions p
WHERE r.tenant_id IS NULL AND r.slug IN ('owner','manager')
AND p.slug IN ('workflow.view','workflow.manage','reports.view');
INSERT IGNORE INTO role_permissions(role_id,permission_id)
SELECT r.id,p.id FROM roles r JOIN permissions p
WHERE r.tenant_id IS NULL AND r.slug='staff'
AND p.slug IN ('workflow.view','reports.view');


-- Phase 4.2.8 canonical private document schema (mirrors migration 011).
-- Phase 4.2.8: private document metadata and versioning.
-- File bytes are stored only when PRIVATE_STORAGE_PATH points outside the web root.
-- Retention and automatic physical deletion remain blocked by ADR-004-004.

CREATE TABLE IF NOT EXISTS secure_documents (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  subject_type VARCHAR(80) NOT NULL,
  subject_id BIGINT UNSIGNED NOT NULL,
  previous_version_id BIGINT UNSIGNED NULL,
  version_number INT UNSIGNED NOT NULL DEFAULT 1,
  storage_key CHAR(64) NOT NULL,
  original_name VARCHAR(255) NOT NULL,
  mime_type VARCHAR(100) NOT NULL,
  byte_size BIGINT UNSIGNED NOT NULL,
  sha256 CHAR(64) NOT NULL,
  status ENUM('active','deleted') NOT NULL DEFAULT 'active',
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_secure_document_storage_key (storage_key),
  UNIQUE KEY uq_secure_document_version (tenant_id,product_id,branch_id,subject_type,subject_id,version_number),
  KEY idx_secure_document_subject (tenant_id,product_id,branch_id,subject_type,subject_id,status),
  CONSTRAINT fk_secure_document_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_secure_document_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_secure_document_previous FOREIGN KEY (previous_version_id) REFERENCES secure_documents(id) ON DELETE SET NULL,
  CONSTRAINT fk_secure_document_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS secure_document_access_events (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  document_id BIGINT UNSIGNED NOT NULL,
  action ENUM('uploaded','viewed','downloaded','deleted','shared','signed_downloaded') NOT NULL,
  actor_user_id INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_secure_document_access (document_id,created_at),
  CONSTRAINT fk_secure_document_access_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_secure_document_access_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_secure_document_access_document FOREIGN KEY (document_id) REFERENCES secure_documents(id) ON DELETE CASCADE,
  CONSTRAINT fk_secure_document_access_actor FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO features(feature_key,name,value_type) VALUES('secure_documents.enabled','Private document storage','boolean');
INSERT IGNORE INTO modules(slug,name,version,status,manifest_json) VALUES(
 'secure-document-engine','موتور اسناد خصوصی و نسخه‌بندی','1.0.0','development',
 '{"schema_version":1,"type":"shared","core_constraint":"*","industries":["restaurant","cafe","salon","education","gym","apparel","real-estate","travel-agency","hotel","auto-repair","car-wash","pet-shop","bakery","florist","laundry","cleaning","photography","event-venue","service-company"],"permissions":["documents.view","documents.manage"],"entitlements":["secure_documents.enabled"],"dependencies":[],"capabilities":[],"data":{"tables":["secure_documents","secure_document_access_events"],"tenant_scoped":true,"product_scoped":true,"branch_scoped":true,"private_storage_required":true,"clinical_data":false,"sensitive":false}}'
);
INSERT IGNORE INTO module_versions(module_id,version,core_constraint,manifest_json,manifest_checksum,status)
SELECT id,version,'*',manifest_json,SHA2(CAST(manifest_json AS CHAR),256),status FROM modules WHERE slug='secure-document-engine';
INSERT IGNORE INTO permissions(slug,name) VALUES('documents.view','مشاهده اسناد خصوصی'),('documents.manage','مدیریت اسناد خصوصی');
INSERT IGNORE INTO module_permissions(module_id,permission_id)
SELECT m.id,p.id FROM modules m JOIN permissions p ON p.slug IN ('documents.view','documents.manage')
WHERE m.slug='secure-document-engine';
INSERT IGNORE INTO module_entitlements(module_id,feature_key,is_required)
SELECT id,'secure_documents.enabled',0 FROM modules WHERE slug='secure-document-engine';
INSERT IGNORE INTO product_modules(product_id,module_id,is_required,version_constraint,is_enabled,config_json)
SELECT p.id,m.id,0,'^1.0.0',1,NULL FROM saas_products p
JOIN modules m ON m.slug='secure-document-engine'
JOIN industries i ON i.id=p.industry_id
WHERE i.slug NOT IN ('clinic','veterinary','other');
INSERT IGNORE INTO industry_modules(industry_id,module_id,requirement,enabled_by_default,sort_order)
SELECT i.id,m.id,'recommended',0,130 FROM industries i
JOIN modules m ON m.slug='secure-document-engine'
WHERE i.slug NOT IN ('clinic','veterinary','other');
INSERT IGNORE INTO role_permissions(role_id,permission_id)
SELECT r.id,p.id FROM roles r JOIN permissions p
WHERE r.tenant_id IS NULL AND r.slug IN ('owner','manager')
AND p.slug IN ('documents.view','documents.manage');
INSERT IGNORE INTO role_permissions(role_id,permission_id)
SELECT r.id,p.id FROM roles r JOIN permissions p
WHERE r.tenant_id IS NULL AND r.slug='staff'
AND p.slug='documents.view';


-- Phase 4.2.1 canonical idempotent inventory movement keys.
CREATE TABLE IF NOT EXISTS inventory_operation_keys (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  idempotency_key VARCHAR(100) NOT NULL,
  payload_hash CHAR(64) NOT NULL,
  movement_id BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_inventory_operation_idempotency (tenant_id,product_id,branch_id,idempotency_key),
  CONSTRAINT fk_inventory_operation_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_inventory_operation_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_inventory_operation_movement FOREIGN KEY (movement_id) REFERENCES inventory_movements(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Phase 4.2.1: allow the same SKU in multiple warehouses of one branch.
SET @menuchi_ddl = IF(
  (SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='inventory_items' AND index_name='uq_inventory_item_sku')>0,
  'ALTER TABLE inventory_items DROP INDEX uq_inventory_item_sku',
  'DO 0'
);
PREPARE menuchi_stmt FROM @menuchi_ddl;
EXECUTE menuchi_stmt;
DEALLOCATE PREPARE menuchi_stmt;
SET @menuchi_ddl = IF(
  (SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='inventory_items' AND index_name='uq_inventory_item_warehouse_sku')=0,
  'CREATE UNIQUE INDEX uq_inventory_item_warehouse_sku ON inventory_items(tenant_id,product_id,branch_id,warehouse_id,sku)',
  'DO 0'
);
PREPARE menuchi_stmt FROM @menuchi_ddl;
EXECUTE menuchi_stmt;
DEALLOCATE PREPARE menuchi_stmt;


-- Phase 4.2.1: enforce exact-scope warehouse foreign key for inventory items.
SET @menuchi_ddl = IF(
  (SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='inventory_warehouses' AND index_name='uq_inventory_warehouse_scope_id')=0,
  'CREATE UNIQUE INDEX uq_inventory_warehouse_scope_id ON inventory_warehouses(id,tenant_id,product_id,branch_id)',
  'DO 0'
);
PREPARE menuchi_stmt FROM @menuchi_ddl;
EXECUTE menuchi_stmt;
DEALLOCATE PREPARE menuchi_stmt;
ALTER TABLE inventory_items MODIFY warehouse_id BIGINT UNSIGNED NOT NULL;
SET @menuchi_ddl = IF(
  (SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='inventory_items' AND index_name='idx_inventory_items_warehouse_scope_fk')=0,
  'CREATE INDEX idx_inventory_items_warehouse_scope_fk ON inventory_items(warehouse_id,tenant_id,product_id,branch_id)',
  'DO 0'
);
PREPARE menuchi_stmt FROM @menuchi_ddl;
EXECUTE menuchi_stmt;
DEALLOCATE PREPARE menuchi_stmt;
SET @menuchi_ddl = IF(
  (SELECT COUNT(*) FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND table_name='inventory_items' AND constraint_name='fk_inventory_items_warehouse')=0,
  'ALTER TABLE inventory_items ADD CONSTRAINT fk_inventory_items_warehouse FOREIGN KEY (warehouse_id,tenant_id,product_id,branch_id) REFERENCES inventory_warehouses(id,tenant_id,product_id,branch_id) ON DELETE RESTRICT',
  'DO 0'
);
PREPARE menuchi_stmt FROM @menuchi_ddl;
EXECUTE menuchi_stmt;
DEALLOCATE PREPARE menuchi_stmt;


-- Phase 4.2: inventory recipe/BOM and kitchen consumption.
-- Phase 4.2: explicit recipe/BOM mapping and idempotent kitchen consumption.
CREATE TABLE IF NOT EXISTS inventory_recipe_headers (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  catalog_product_id INT UNSIGNED NOT NULL,
  recipe_code VARCHAR(60) NOT NULL,
  recipe_name VARCHAR(160) NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_inventory_recipe_catalog (tenant_id,product_id,branch_id,catalog_product_id),
  UNIQUE KEY uq_inventory_recipe_code (tenant_id,product_id,branch_id,recipe_code),
  KEY idx_inventory_recipe_scope (tenant_id,product_id,branch_id,is_active),
  CONSTRAINT fk_inventory_recipe_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_inventory_recipe_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_inventory_recipe_catalog FOREIGN KEY (catalog_product_id) REFERENCES products(id) ON DELETE CASCADE,
  CONSTRAINT fk_inventory_recipe_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS inventory_recipe_lines (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  recipe_id BIGINT UNSIGNED NOT NULL,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  inventory_item_id BIGINT UNSIGNED NOT NULL,
  quantity_per_unit DECIMAL(14,3) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_inventory_recipe_line_item (recipe_id,inventory_item_id),
  KEY idx_inventory_recipe_line_scope (tenant_id,product_id,branch_id,inventory_item_id),
  CONSTRAINT fk_inventory_recipe_line_header FOREIGN KEY (recipe_id) REFERENCES inventory_recipe_headers(id) ON DELETE CASCADE,
  CONSTRAINT fk_inventory_recipe_line_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_inventory_recipe_line_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_inventory_recipe_line_item FOREIGN KEY (inventory_item_id) REFERENCES inventory_items(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS inventory_recipe_consumptions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  kitchen_ticket_id BIGINT UNSIGNED NOT NULL,
  order_id BIGINT UNSIGNED NOT NULL,
  idempotency_key VARCHAR(120) NOT NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_inventory_recipe_consumption_ticket (tenant_id,product_id,kitchen_ticket_id),
  UNIQUE KEY uq_inventory_recipe_consumption_key (tenant_id,product_id,idempotency_key),
  KEY idx_inventory_recipe_consumption_order (tenant_id,product_id,order_id),
  CONSTRAINT fk_inventory_recipe_consumption_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_inventory_recipe_consumption_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_inventory_recipe_consumption_ticket FOREIGN KEY (kitchen_ticket_id) REFERENCES hospitality_kitchen_tickets(id) ON DELETE CASCADE,
  CONSTRAINT fk_inventory_recipe_consumption_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
  CONSTRAINT fk_inventory_recipe_consumption_actor FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS inventory_recipe_consumption_lines (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  consumption_id BIGINT UNSIGNED NOT NULL,
  inventory_item_id BIGINT UNSIGNED NOT NULL,
  quantity DECIMAL(14,3) NOT NULL,
  unit_cost DECIMAL(14,2) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_inventory_recipe_consumption_line (consumption_id,inventory_item_id),
  CONSTRAINT fk_inventory_recipe_consumption_line_header FOREIGN KEY (consumption_id) REFERENCES inventory_recipe_consumptions(id) ON DELETE CASCADE,
  CONSTRAINT fk_inventory_recipe_consumption_line_item FOREIGN KEY (inventory_item_id) REFERENCES inventory_items(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Phase 4.2: salon vertical bridge to shared Resource/Booking/CRM engines.
-- Phase 4.2: bridge legacy salon appointments and staff to shared Resource/Booking and CRM.
SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='salon_staff' AND column_name='resource_id')=0,'ALTER TABLE salon_staff ADD COLUMN resource_id BIGINT UNSIGNED NULL AFTER user_id','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;

SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='salon_appointments' AND column_name='booking_id')=0,'ALTER TABLE salon_appointments ADD COLUMN booking_id BIGINT UNSIGNED NULL AFTER staff_id','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;
SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='salon_appointments' AND column_name='customer_profile_id')=0,'ALTER TABLE salon_appointments ADD COLUMN customer_profile_id BIGINT UNSIGNED NULL AFTER booking_id','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;
SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='salon_appointments' AND column_name='idempotency_key')=0,'ALTER TABLE salon_appointments ADD COLUMN idempotency_key VARCHAR(100) NULL AFTER customer_profile_id','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;

INSERT INTO resources(tenant_id,product_id,branch_id,resource_type,code,name,capacity_units,availability_mode,status)
SELECT s.tenant_id,s.product_id,s.branch_id,'staff',CONCAT('SALON-STAFF-',s.id),s.display_name,1,'always',IF(s.is_active=1,'active','inactive')
FROM salon_staff s
LEFT JOIN resources r ON r.tenant_id=s.tenant_id AND r.product_id=s.product_id AND r.branch_id=s.branch_id AND r.code=CONCAT('SALON-STAFF-',s.id)
WHERE r.id IS NULL;
UPDATE salon_staff s
JOIN resources r ON r.tenant_id=s.tenant_id AND r.product_id=s.product_id AND r.branch_id=s.branch_id AND r.code=CONCAT('SALON-STAFF-',s.id)
SET s.resource_id=r.id
WHERE s.resource_id IS NULL;

INSERT INTO bookings(tenant_id,product_id,branch_id,code,title,starts_at,ends_at,status,idempotency_key,note,created_by)
SELECT a.tenant_id,a.product_id,a.branch_id,CONCAT('SALON-APPT-',a.id),CONCAT('Salon appointment #',a.id),a.starts_at,a.ends_at,a.status,CONCAT('salon-appointment:',a.id),a.note,a.created_by
FROM salon_appointments a
LEFT JOIN bookings b ON b.tenant_id=a.tenant_id AND b.product_id=a.product_id AND b.idempotency_key=CONCAT('salon-appointment:',a.id)
WHERE b.id IS NULL;
INSERT INTO booking_resources(tenant_id,product_id,branch_id,booking_id,resource_id,capacity_units)
SELECT a.tenant_id,a.product_id,a.branch_id,b.id,s.resource_id,1
FROM salon_appointments a
JOIN salon_staff s ON s.id=a.staff_id AND s.tenant_id=a.tenant_id AND s.product_id=a.product_id
JOIN bookings b ON b.tenant_id=a.tenant_id AND b.product_id=a.product_id AND b.idempotency_key=CONCAT('salon-appointment:',a.id)
LEFT JOIN booking_resources br ON br.booking_id=b.id AND br.resource_id=s.resource_id
WHERE s.resource_id IS NOT NULL AND br.id IS NULL;
UPDATE salon_appointments a
JOIN bookings b ON b.tenant_id=a.tenant_id AND b.product_id=a.product_id AND b.idempotency_key=CONCAT('salon-appointment:',a.id)
SET a.booking_id=b.id
WHERE a.booking_id IS NULL;
UPDATE salon_appointments SET idempotency_key=CONCAT('salon-appointment:',id) WHERE idempotency_key IS NULL;

SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='salon_appointments' AND index_name='uq_salon_appointment_booking')=0,'CREATE UNIQUE INDEX uq_salon_appointment_booking ON salon_appointments(booking_id)','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;
SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='salon_appointments' AND index_name='uq_salon_appointment_idempotency')=0,'CREATE UNIQUE INDEX uq_salon_appointment_idempotency ON salon_appointments(tenant_id,product_id,idempotency_key)','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;

SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND table_name='salon_staff' AND constraint_name='fk_salon_staff_resource')=0,'ALTER TABLE salon_staff ADD CONSTRAINT fk_salon_staff_resource FOREIGN KEY(resource_id) REFERENCES resources(id) ON DELETE SET NULL','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;
SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND table_name='salon_appointments' AND constraint_name='fk_salon_appointment_booking')=0,'ALTER TABLE salon_appointments ADD CONSTRAINT fk_salon_appointment_booking FOREIGN KEY(booking_id) REFERENCES bookings(id) ON DELETE SET NULL','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;
SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND table_name='salon_appointments' AND constraint_name='fk_salon_appointment_customer_profile')=0,'ALTER TABLE salon_appointments ADD CONSTRAINT fk_salon_appointment_customer_profile FOREIGN KEY(customer_profile_id) REFERENCES customer_profiles(id) ON DELETE SET NULL','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;


-- Phase 4.2: CRM/workforce links for industry records.
-- Phase 4.2: explicit CRM and workforce associations for all 17 vertical workflows.
CREATE TABLE IF NOT EXISTS industry_record_links (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  industry_slug VARCHAR(40) NOT NULL,
  record_id BIGINT UNSIGNED NOT NULL,
  customer_profile_id BIGINT UNSIGNED NULL,
  staff_profile_id BIGINT UNSIGNED NULL,
  staff_assignment_id BIGINT UNSIGNED NULL,
  booking_id BIGINT UNSIGNED NULL,
  production_recipe_id BIGINT UNSIGNED NULL,
  production_batch_id BIGINT UNSIGNED NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_industry_record_link (tenant_id,product_id,branch_id,industry_slug,record_id),
  UNIQUE KEY uq_industry_record_staff_assignment (staff_assignment_id),
  UNIQUE KEY uq_industry_record_booking (booking_id),
  UNIQUE KEY uq_industry_record_production_batch (production_batch_id),
  KEY idx_industry_record_link_customer (tenant_id,product_id,customer_profile_id),
  KEY idx_industry_record_link_staff (tenant_id,product_id,staff_profile_id),
  KEY idx_industry_record_production_recipe (tenant_id,product_id,branch_id,production_recipe_id),
  CONSTRAINT fk_industry_record_link_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_industry_record_link_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_industry_record_link_customer FOREIGN KEY (customer_profile_id) REFERENCES customer_profiles(id) ON DELETE SET NULL,
  CONSTRAINT fk_industry_record_link_staff FOREIGN KEY (staff_profile_id) REFERENCES staff_profiles(id) ON DELETE SET NULL,
  CONSTRAINT fk_industry_record_link_assignment FOREIGN KEY (staff_assignment_id) REFERENCES staff_assignments(id) ON DELETE SET NULL,
  CONSTRAINT fk_industry_record_link_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE SET NULL,
  CONSTRAINT fk_industry_record_link_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Phase 4.2.4: branch-scoped CRM tags and append-only customer interaction timeline.
-- No identity matching, automatic merge, clinical content or message-body storage is introduced.

CREATE TABLE IF NOT EXISTS customer_tags (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  slug VARCHAR(40) NOT NULL,
  label VARCHAR(80) NOT NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_customer_tag_scope_slug (tenant_id,product_id,branch_id,slug),
  KEY idx_customer_tag_scope (tenant_id,product_id,branch_id,label),
  CONSTRAINT fk_customer_tag_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_customer_tag_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_customer_tag_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS customer_tag_assignments (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  customer_id BIGINT UNSIGNED NOT NULL,
  tag_id BIGINT UNSIGNED NOT NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_customer_tag_assignment (customer_id,tag_id),
  KEY idx_customer_tag_assignment_scope (tenant_id,product_id,branch_id,tag_id,customer_id),
  CONSTRAINT fk_customer_tag_assignment_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_customer_tag_assignment_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_customer_tag_assignment_customer FOREIGN KEY (customer_id) REFERENCES customer_profiles(id) ON DELETE CASCADE,
  CONSTRAINT fk_customer_tag_assignment_tag FOREIGN KEY (tag_id) REFERENCES customer_tags(id) ON DELETE CASCADE,
  CONSTRAINT fk_customer_tag_assignment_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS customer_interactions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  customer_id BIGINT UNSIGNED NOT NULL,
  interaction_type ENUM('note','call','meeting','email','sms','booking','order','support','status_change') NOT NULL,
  subject_type VARCHAR(40) NULL,
  subject_id BIGINT UNSIGNED NULL,
  summary VARCHAR(500) NOT NULL,
  idempotency_key VARCHAR(100) NULL,
  actor_user_id INT UNSIGNED NULL,
  occurred_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_customer_interaction_idempotency (tenant_id,product_id,branch_id,idempotency_key),
  KEY idx_customer_interaction_timeline (tenant_id,product_id,branch_id,customer_id,occurred_at,id),
  CONSTRAINT fk_customer_interaction_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_customer_interaction_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_customer_interaction_customer FOREIGN KEY (customer_id) REFERENCES customer_profiles(id) ON DELETE CASCADE,
  CONSTRAINT fk_customer_interaction_actor FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Phase 4.2.1: explicit one-to-one inventory links for stock-bearing vertical records.
-- Linking is opt-in; an existing vertical stock_qty value is never silently imported as ledger stock.
CREATE TABLE IF NOT EXISTS industry_inventory_links (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 tenant_id INT UNSIGNED NOT NULL,
 product_id INT UNSIGNED NOT NULL,
 branch_id INT UNSIGNED NOT NULL DEFAULT 0,
 industry_slug VARCHAR(40) NOT NULL,
 record_id BIGINT UNSIGNED NOT NULL,
 inventory_item_id BIGINT UNSIGNED NOT NULL,
 created_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_industry_inventory_record(tenant_id,product_id,branch_id,industry_slug,record_id),
 UNIQUE KEY uq_industry_inventory_item(inventory_item_id),
 KEY idx_industry_inventory_scope(tenant_id,product_id,branch_id,industry_slug),
 CONSTRAINT fk_industry_inventory_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
 CONSTRAINT fk_industry_inventory_product FOREIGN KEY(product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
 CONSTRAINT fk_industry_inventory_item FOREIGN KEY(inventory_item_id) REFERENCES inventory_items(id) ON DELETE RESTRICT,
 CONSTRAINT fk_industry_inventory_creator FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Phase 4.2.2/4.2.3: resource buffers and atomic recurring booking series.
CREATE TABLE IF NOT EXISTS resource_booking_policies (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 tenant_id INT UNSIGNED NOT NULL,
 product_id INT UNSIGNED NOT NULL,
 resource_id BIGINT UNSIGNED NOT NULL,
 buffer_before_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 0,
 buffer_after_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 0,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_resource_booking_policy(resource_id),
 KEY idx_resource_booking_policy_scope(tenant_id,product_id,resource_id),
 CONSTRAINT fk_resource_booking_policy_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
 CONSTRAINT fk_resource_booking_policy_product FOREIGN KEY(product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
 CONSTRAINT fk_resource_booking_policy_resource FOREIGN KEY(resource_id) REFERENCES resources(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS booking_recurrence_groups (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 tenant_id INT UNSIGNED NOT NULL,
 product_id INT UNSIGNED NOT NULL,
 branch_id INT UNSIGNED NOT NULL DEFAULT 0,
 series_key VARCHAR(80) NOT NULL,
 frequency ENUM('daily','weekly') NOT NULL,
 interval_count TINYINT UNSIGNED NOT NULL,
 occurrence_count TINYINT UNSIGNED NOT NULL,
 payload_hash CHAR(64) NOT NULL,
 created_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_booking_recurrence_series(tenant_id,product_id,branch_id,series_key),
 KEY idx_booking_recurrence_scope(tenant_id,product_id,branch_id,created_at),
 CONSTRAINT fk_booking_recurrence_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
 CONSTRAINT fk_booking_recurrence_product FOREIGN KEY(product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
 CONSTRAINT fk_booking_recurrence_creator FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS booking_recurrence_instances (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 tenant_id INT UNSIGNED NOT NULL,
 product_id INT UNSIGNED NOT NULL,
 branch_id INT UNSIGNED NOT NULL DEFAULT 0,
 group_id BIGINT UNSIGNED NOT NULL,
 booking_id BIGINT UNSIGNED NOT NULL,
 occurrence_index TINYINT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_booking_recurrence_instance(group_id,occurrence_index),
 UNIQUE KEY uq_booking_recurrence_booking(booking_id),
 KEY idx_booking_recurrence_instance_scope(tenant_id,product_id,branch_id,group_id),
 CONSTRAINT fk_booking_recurrence_instance_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
 CONSTRAINT fk_booking_recurrence_instance_product FOREIGN KEY(product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
 CONSTRAINT fk_booking_recurrence_instance_group FOREIGN KEY(group_id) REFERENCES booking_recurrence_groups(id) ON DELETE CASCADE,
 CONSTRAINT fk_booking_recurrence_instance_booking FOREIGN KEY(booking_id) REFERENCES bookings(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Phase 4.2.1: reusable production recipes and atomic batch execution.
ALTER TABLE inventory_movements MODIFY movement_type ENUM('purchase','sale','consumption','return','adjustment','transfer_out','transfer_in','waste','purchase_return','production') NOT NULL;

CREATE TABLE IF NOT EXISTS inventory_production_recipes (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 tenant_id INT UNSIGNED NOT NULL,
 product_id INT UNSIGNED NOT NULL,
 branch_id INT UNSIGNED NOT NULL DEFAULT 0,
 recipe_code VARCHAR(60) NOT NULL,
 recipe_name VARCHAR(160) NOT NULL,
 output_item_id BIGINT UNSIGNED NOT NULL,
 output_quantity DECIMAL(14,3) NOT NULL,
 is_active TINYINT(1) NOT NULL DEFAULT 1,
 created_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_inventory_production_recipe_code(tenant_id,product_id,branch_id,recipe_code),
 KEY idx_inventory_production_recipe_scope(tenant_id,product_id,branch_id,is_active),
 CONSTRAINT fk_inventory_production_recipe_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
 CONSTRAINT fk_inventory_production_recipe_product FOREIGN KEY(product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
 CONSTRAINT fk_inventory_production_recipe_output FOREIGN KEY(output_item_id) REFERENCES inventory_items(id) ON DELETE RESTRICT,
 CONSTRAINT fk_inventory_production_recipe_creator FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS inventory_production_recipe_lines (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 recipe_id BIGINT UNSIGNED NOT NULL,
 tenant_id INT UNSIGNED NOT NULL,
 product_id INT UNSIGNED NOT NULL,
 branch_id INT UNSIGNED NOT NULL DEFAULT 0,
 inventory_item_id BIGINT UNSIGNED NOT NULL,
 quantity_per_batch DECIMAL(14,3) NOT NULL,
 PRIMARY KEY(id),
 UNIQUE KEY uq_inventory_production_recipe_line(recipe_id,inventory_item_id),
 KEY idx_inventory_production_recipe_line_scope(tenant_id,product_id,branch_id,inventory_item_id),
 CONSTRAINT fk_inventory_production_line_recipe FOREIGN KEY(recipe_id) REFERENCES inventory_production_recipes(id) ON DELETE CASCADE,
 CONSTRAINT fk_inventory_production_line_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
 CONSTRAINT fk_inventory_production_line_product FOREIGN KEY(product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
 CONSTRAINT fk_inventory_production_line_item FOREIGN KEY(inventory_item_id) REFERENCES inventory_items(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS inventory_production_batches (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 tenant_id INT UNSIGNED NOT NULL,
 product_id INT UNSIGNED NOT NULL,
 branch_id INT UNSIGNED NOT NULL DEFAULT 0,
 recipe_id BIGINT UNSIGNED NOT NULL,
 batch_code VARCHAR(60) NOT NULL,
 batch_quantity DECIMAL(14,3) NOT NULL,
 idempotency_key VARCHAR(100) NOT NULL,
 payload_hash CHAR(64) NOT NULL,
 created_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_inventory_production_batch_code(tenant_id,product_id,branch_id,batch_code),
 UNIQUE KEY uq_inventory_production_batch_idempotency(tenant_id,product_id,branch_id,idempotency_key),
 KEY idx_inventory_production_batch_scope(tenant_id,product_id,branch_id,created_at),
 CONSTRAINT fk_inventory_production_batch_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
 CONSTRAINT fk_inventory_production_batch_product FOREIGN KEY(product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
 CONSTRAINT fk_inventory_production_batch_recipe FOREIGN KEY(recipe_id) REFERENCES inventory_production_recipes(id) ON DELETE RESTRICT,
 CONSTRAINT fk_inventory_production_batch_creator FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;



CREATE TABLE IF NOT EXISTS inventory_production_batch_lines (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 tenant_id INT UNSIGNED NOT NULL,
 product_id INT UNSIGNED NOT NULL,
 branch_id INT UNSIGNED NOT NULL DEFAULT 0,
 batch_id BIGINT UNSIGNED NOT NULL,
 inventory_item_id BIGINT UNSIGNED NOT NULL,
 movement_type ENUM('consumption','production') NOT NULL,
 quantity DECIMAL(14,3) NOT NULL,
 unit_cost DECIMAL(14,2) NOT NULL DEFAULT 0,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 KEY idx_inventory_production_batch_line_scope(tenant_id,product_id,branch_id,batch_id),
 KEY idx_inventory_production_batch_line_item(inventory_item_id,batch_id),
 CONSTRAINT fk_inventory_production_batch_line_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
 CONSTRAINT fk_inventory_production_batch_line_product FOREIGN KEY(product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
 CONSTRAINT fk_inventory_production_batch_line_batch FOREIGN KEY(batch_id) REFERENCES inventory_production_batches(id) ON DELETE CASCADE,
 CONSTRAINT fk_inventory_production_batch_line_item FOREIGN KEY(inventory_item_id) REFERENCES inventory_items(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Phase 4.2.8: expiring, single-use signed download links for private documents.
ALTER TABLE secure_document_access_events MODIFY action ENUM('uploaded','viewed','downloaded','deleted','shared','signed_downloaded') NOT NULL;

CREATE TABLE IF NOT EXISTS secure_document_download_tokens (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 tenant_id INT UNSIGNED NOT NULL,
 product_id INT UNSIGNED NOT NULL,
 branch_id INT UNSIGNED NOT NULL DEFAULT 0,
 document_id BIGINT UNSIGNED NOT NULL,
 token_hash CHAR(64) NOT NULL,
 expires_at DATETIME NOT NULL,
 used_at DATETIME NULL,
 created_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_secure_document_token_hash(token_hash),
 KEY idx_secure_document_token_expiry(expires_at,used_at),
 KEY idx_secure_document_token_scope(tenant_id,product_id,branch_id,document_id),
 CONSTRAINT fk_secure_document_token_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
 CONSTRAINT fk_secure_document_token_product FOREIGN KEY(product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
 CONSTRAINT fk_secure_document_token_document FOREIGN KEY(document_id) REFERENCES secure_documents(id) ON DELETE CASCADE,
 CONSTRAINT fk_secure_document_token_creator FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Phase 4.2.7: configurable booking workflow event to notification-template routing.
CREATE TABLE IF NOT EXISTS notification_event_routes (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 tenant_id INT UNSIGNED NOT NULL,
 product_id INT UNSIGNED NOT NULL,
 branch_id INT UNSIGNED NOT NULL DEFAULT 0,
 event_key VARCHAR(100) NOT NULL,
 aggregate_type VARCHAR(80) NOT NULL,
 action_key VARCHAR(80) NOT NULL DEFAULT '*',
 template_key VARCHAR(80) NOT NULL,
 is_active TINYINT(1) NOT NULL DEFAULT 1,
 created_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_notification_event_route(tenant_id,product_id,branch_id,event_key,aggregate_type,action_key),
 KEY idx_notification_event_route_scope(tenant_id,product_id,branch_id,is_active),
 CONSTRAINT fk_notification_event_route_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
 CONSTRAINT fk_notification_event_route_product FOREIGN KEY(product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
 CONSTRAINT fk_notification_event_route_creator FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Phase 4.2.1: idempotent FK creation for bakery production associations.
SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND table_name='industry_record_links' AND constraint_name='fk_industry_record_production_recipe')=0,'ALTER TABLE industry_record_links ADD CONSTRAINT fk_industry_record_production_recipe FOREIGN KEY (production_recipe_id) REFERENCES inventory_production_recipes(id) ON DELETE RESTRICT','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;
SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND table_name='industry_record_links' AND constraint_name='fk_industry_record_production_batch')=0,'ALTER TABLE industry_record_links ADD CONSTRAINT fk_industry_record_production_batch FOREIGN KEY (production_batch_id) REFERENCES inventory_production_batches(id) ON DELETE RESTRICT','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;

-- Phase 4.2.1: auditable, idempotent customer and supplier inventory returns.
CREATE TABLE IF NOT EXISTS inventory_returns (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 tenant_id INT UNSIGNED NOT NULL,
 product_id INT UNSIGNED NOT NULL,
 branch_id INT UNSIGNED NOT NULL DEFAULT 0,
 warehouse_id BIGINT UNSIGNED NOT NULL,
 return_type ENUM('customer_return','supplier_return') NOT NULL,
 code VARCHAR(60) NOT NULL,
 idempotency_key VARCHAR(100) NOT NULL,
 payload_hash CHAR(64) NOT NULL,
 status ENUM('draft','posted','canceled') NOT NULL DEFAULT 'draft',
 note VARCHAR(255) NOT NULL DEFAULT '',
 actor_user_id INT UNSIGNED NULL,
 posted_at DATETIME NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_inventory_return_code(tenant_id,product_id,branch_id,code),
 UNIQUE KEY uq_inventory_return_idempotency(tenant_id,product_id,branch_id,idempotency_key),
 KEY idx_inventory_return_scope_status(tenant_id,product_id,branch_id,status,created_at),
 KEY idx_inventory_return_warehouse(warehouse_id),
 CONSTRAINT fk_inventory_return_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
 CONSTRAINT fk_inventory_return_product FOREIGN KEY(product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
 CONSTRAINT fk_inventory_return_warehouse FOREIGN KEY(warehouse_id) REFERENCES inventory_warehouses(id) ON DELETE RESTRICT,
 CONSTRAINT fk_inventory_return_actor FOREIGN KEY(actor_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS inventory_return_lines (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 return_id BIGINT UNSIGNED NOT NULL,
 item_id BIGINT UNSIGNED NOT NULL,
 quantity DECIMAL(14,3) NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_inventory_return_line(return_id,item_id),
 KEY idx_inventory_return_line_item(item_id,return_id),
 CONSTRAINT fk_inventory_return_line_return FOREIGN KEY(return_id) REFERENCES inventory_returns(id) ON DELETE CASCADE,
 CONSTRAINT fk_inventory_return_line_item FOREIGN KEY(item_id) REFERENCES inventory_items(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Phase 4.3: explicit florist and laundry material plans; keep in sync with migration 023.
-- Phase 4.3: explicit material plans and idempotent consumption for florist and laundry.
-- Quantities are always entered in the linked inventory item's base unit.
CREATE TABLE IF NOT EXISTS industry_material_recipe_headers (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 tenant_id INT UNSIGNED NOT NULL,
 product_id INT UNSIGNED NOT NULL,
 branch_id INT UNSIGNED NOT NULL DEFAULT 0,
 industry_slug VARCHAR(40) NOT NULL,
 record_id BIGINT UNSIGNED NOT NULL,
 quantity_basis ENUM('per_order','per_item') NOT NULL,
 created_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_industry_material_recipe_record(tenant_id,product_id,branch_id,industry_slug,record_id),
 KEY idx_industry_material_recipe_scope(tenant_id,product_id,branch_id,industry_slug),
 CONSTRAINT fk_industry_material_recipe_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
 CONSTRAINT fk_industry_material_recipe_product FOREIGN KEY(product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
 CONSTRAINT fk_industry_material_recipe_creator FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS industry_material_recipe_lines (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 recipe_id BIGINT UNSIGNED NOT NULL,
 tenant_id INT UNSIGNED NOT NULL,
 product_id INT UNSIGNED NOT NULL,
 branch_id INT UNSIGNED NOT NULL DEFAULT 0,
 inventory_item_id BIGINT UNSIGNED NOT NULL,
 quantity_per_basis DECIMAL(14,3) NOT NULL,
 PRIMARY KEY(id),
 UNIQUE KEY uq_industry_material_recipe_line(recipe_id,inventory_item_id),
 KEY idx_industry_material_recipe_line_scope(tenant_id,product_id,branch_id,inventory_item_id),
 CONSTRAINT fk_industry_material_recipe_line_header FOREIGN KEY(recipe_id) REFERENCES industry_material_recipe_headers(id) ON DELETE CASCADE,
 CONSTRAINT fk_industry_material_recipe_line_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
 CONSTRAINT fk_industry_material_recipe_line_product FOREIGN KEY(product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
 CONSTRAINT fk_industry_material_recipe_line_item FOREIGN KEY(inventory_item_id) REFERENCES inventory_items(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS industry_material_consumptions (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 tenant_id INT UNSIGNED NOT NULL,
 product_id INT UNSIGNED NOT NULL,
 branch_id INT UNSIGNED NOT NULL DEFAULT 0,
 industry_slug VARCHAR(40) NOT NULL,
 record_id BIGINT UNSIGNED NOT NULL,
 recipe_id BIGINT UNSIGNED NOT NULL,
 quantity_basis_count SMALLINT UNSIGNED NOT NULL,
 created_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_industry_material_consumption_record(tenant_id,product_id,branch_id,industry_slug,record_id),
 UNIQUE KEY uq_industry_material_consumption_recipe(recipe_id),
 KEY idx_industry_material_consumption_scope(tenant_id,product_id,branch_id,industry_slug,created_at),
 CONSTRAINT fk_industry_material_consumption_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
 CONSTRAINT fk_industry_material_consumption_product FOREIGN KEY(product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
 CONSTRAINT fk_industry_material_consumption_recipe FOREIGN KEY(recipe_id) REFERENCES industry_material_recipe_headers(id) ON DELETE RESTRICT,
 CONSTRAINT fk_industry_material_consumption_creator FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS industry_material_consumption_lines (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 consumption_id BIGINT UNSIGNED NOT NULL,
 tenant_id INT UNSIGNED NOT NULL,
 product_id INT UNSIGNED NOT NULL,
 branch_id INT UNSIGNED NOT NULL DEFAULT 0,
 inventory_item_id BIGINT UNSIGNED NOT NULL,
 quantity DECIMAL(14,3) NOT NULL,
 unit_cost DECIMAL(14,2) NOT NULL DEFAULT 0,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 KEY idx_industry_material_consumption_line_scope(tenant_id,product_id,branch_id,consumption_id),
 CONSTRAINT fk_industry_material_consumption_line_header FOREIGN KEY(consumption_id) REFERENCES industry_material_consumptions(id) ON DELETE CASCADE,
 CONSTRAINT fk_industry_material_consumption_line_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
 CONSTRAINT fk_industry_material_consumption_line_product FOREIGN KEY(product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
 CONSTRAINT fk_industry_material_consumption_line_item FOREIGN KEY(inventory_item_id) REFERENCES inventory_items(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Phase 4.3: product-scoped commerce order/return tables; see migration 024.
-- Phase 4.3: product-scoped commerce orders and inventory-backed returns for Apparel and Pet Shop.
-- Price is retained only as a catalog snapshot; no tax, discount, payment or settlement semantics are inferred.
CREATE TABLE IF NOT EXISTS industry_commerce_orders (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 tenant_id INT UNSIGNED NOT NULL,
 product_id INT UNSIGNED NOT NULL,
 branch_id INT UNSIGNED NOT NULL DEFAULT 0,
 industry_slug VARCHAR(40) NOT NULL,
 code VARCHAR(60) NOT NULL,
 status ENUM('draft','reserving','confirmed','fulfilling','fulfilled','canceling','partially_returned','returned','canceled') NOT NULL DEFAULT 'draft',
 idempotency_key VARCHAR(100) NOT NULL,
 payload_hash CHAR(64) NOT NULL,
 created_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_industry_commerce_order_code(tenant_id,product_id,branch_id,industry_slug,code),
 UNIQUE KEY uq_industry_commerce_order_idempotency(tenant_id,product_id,branch_id,industry_slug,idempotency_key),
 KEY idx_industry_commerce_order_scope(tenant_id,product_id,branch_id,industry_slug,status,created_at),
 CONSTRAINT fk_industry_commerce_order_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
 CONSTRAINT fk_industry_commerce_order_product FOREIGN KEY(product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
 CONSTRAINT fk_industry_commerce_order_creator FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS industry_commerce_order_lines (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 order_id BIGINT UNSIGNED NOT NULL,
 tenant_id INT UNSIGNED NOT NULL,
 product_id INT UNSIGNED NOT NULL,
 branch_id INT UNSIGNED NOT NULL DEFAULT 0,
 record_id BIGINT UNSIGNED NOT NULL,
 inventory_item_id BIGINT UNSIGNED NOT NULL,
 sku_snapshot VARCHAR(80) NOT NULL,
 item_name_snapshot VARCHAR(160) NOT NULL,
 unit_price_snapshot BIGINT UNSIGNED NOT NULL DEFAULT 0,
 quantity DECIMAL(14,3) NOT NULL,
 returned_quantity DECIMAL(14,3) NOT NULL DEFAULT 0,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_industry_commerce_order_record(order_id,record_id),
 KEY idx_industry_commerce_order_line_scope(tenant_id,product_id,branch_id,order_id),
 KEY idx_industry_commerce_order_line_inventory(inventory_item_id,order_id),
 CONSTRAINT fk_industry_commerce_order_line_header FOREIGN KEY(order_id) REFERENCES industry_commerce_orders(id) ON DELETE CASCADE,
 CONSTRAINT fk_industry_commerce_order_line_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
 CONSTRAINT fk_industry_commerce_order_line_product FOREIGN KEY(product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
 CONSTRAINT fk_industry_commerce_order_line_inventory FOREIGN KEY(inventory_item_id) REFERENCES inventory_items(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS industry_commerce_returns (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 tenant_id INT UNSIGNED NOT NULL,
 product_id INT UNSIGNED NOT NULL,
 branch_id INT UNSIGNED NOT NULL DEFAULT 0,
 industry_slug VARCHAR(40) NOT NULL,
 order_id BIGINT UNSIGNED NOT NULL,
 code VARCHAR(60) NOT NULL,
 idempotency_key VARCHAR(100) NOT NULL,
 payload_hash CHAR(64) NOT NULL,
 created_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_industry_commerce_return_code(tenant_id,product_id,branch_id,industry_slug,code),
 UNIQUE KEY uq_industry_commerce_return_idempotency(tenant_id,product_id,branch_id,industry_slug,idempotency_key),
 KEY idx_industry_commerce_return_order(tenant_id,product_id,branch_id,order_id,created_at),
 CONSTRAINT fk_industry_commerce_return_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
 CONSTRAINT fk_industry_commerce_return_product FOREIGN KEY(product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
 CONSTRAINT fk_industry_commerce_return_order FOREIGN KEY(order_id) REFERENCES industry_commerce_orders(id) ON DELETE RESTRICT,
 CONSTRAINT fk_industry_commerce_return_creator FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS industry_commerce_return_lines (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 return_id BIGINT UNSIGNED NOT NULL,
 tenant_id INT UNSIGNED NOT NULL,
 product_id INT UNSIGNED NOT NULL,
 branch_id INT UNSIGNED NOT NULL DEFAULT 0,
 order_line_id BIGINT UNSIGNED NOT NULL,
 inventory_item_id BIGINT UNSIGNED NOT NULL,
 quantity DECIMAL(14,3) NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_industry_commerce_return_order_line(return_id,order_line_id),
 KEY idx_industry_commerce_return_line_scope(tenant_id,product_id,branch_id,return_id),
 CONSTRAINT fk_industry_commerce_return_line_header FOREIGN KEY(return_id) REFERENCES industry_commerce_returns(id) ON DELETE CASCADE,
 CONSTRAINT fk_industry_commerce_return_line_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
 CONSTRAINT fk_industry_commerce_return_line_product FOREIGN KEY(product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
 CONSTRAINT fk_industry_commerce_return_line_order_line FOREIGN KEY(order_line_id) REFERENCES industry_commerce_order_lines(id) ON DELETE RESTRICT,
 CONSTRAINT fk_industry_commerce_return_line_inventory FOREIGN KEY(inventory_item_id) REFERENCES inventory_items(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- Phase 4.3: item-level laundry traceability; see migration 025.
-- Phase 4.3: item-level laundry intake, traceable labels and quality workflow.
CREATE TABLE IF NOT EXISTS laundry_order_items (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 tenant_id INT UNSIGNED NOT NULL,
 product_id INT UNSIGNED NOT NULL,
 branch_id INT UNSIGNED NOT NULL DEFAULT 0,
 order_id BIGINT UNSIGNED NOT NULL,
 label_code VARCHAR(40) NOT NULL,
 item_type VARCHAR(60) NOT NULL,
 color VARCHAR(40) NOT NULL DEFAULT '',
 condition_notes VARCHAR(255) NOT NULL DEFAULT '',
 status ENUM('received','sorted','washing','drying','ironing','quality_check','quality_failed','ready','delivered','damaged','lost') NOT NULL DEFAULT 'received',
 created_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_laundry_order_item_label(tenant_id,product_id,branch_id,order_id,label_code),
 KEY idx_laundry_order_item_status(tenant_id,product_id,branch_id,order_id,status),
 CONSTRAINT fk_laundry_order_item_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
 CONSTRAINT fk_laundry_order_item_product FOREIGN KEY(product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
 CONSTRAINT fk_laundry_order_item_order FOREIGN KEY(order_id) REFERENCES laundry_orders(id) ON DELETE CASCADE,
 CONSTRAINT fk_laundry_order_item_creator FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Phase 4.3: product ownership columns; NULL preserves unclassified legacy records.
SET @ddl=IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='menus' AND column_name='saas_product_id')=0,'ALTER TABLE menus ADD COLUMN saas_product_id INT UNSIGNED NULL AFTER tenant_id','SELECT 1');
PREPARE phase43_canonical_stmt FROM @ddl; EXECUTE phase43_canonical_stmt; DEALLOCATE PREPARE phase43_canonical_stmt;
SET @ddl=IF((SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='menus' AND index_name='idx_menus_saas_product')=0,'CREATE INDEX idx_menus_saas_product ON menus(tenant_id,saas_product_id,is_default)','SELECT 1');
PREPARE phase43_canonical_stmt FROM @ddl; EXECUTE phase43_canonical_stmt; DEALLOCATE PREPARE phase43_canonical_stmt;
SET @ddl=IF((SELECT COUNT(*) FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND table_name='menus' AND constraint_name='fk_menus_saas_product')=0,'ALTER TABLE menus ADD CONSTRAINT fk_menus_saas_product FOREIGN KEY(saas_product_id) REFERENCES saas_products(id) ON DELETE RESTRICT','SELECT 1');
PREPARE phase43_canonical_stmt FROM @ddl; EXECUTE phase43_canonical_stmt; DEALLOCATE PREPARE phase43_canonical_stmt;
SET @ddl=IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='orders' AND column_name='saas_product_id')=0,'ALTER TABLE orders ADD COLUMN saas_product_id INT UNSIGNED NULL AFTER tenant_id','SELECT 1');
PREPARE phase43_canonical_stmt FROM @ddl; EXECUTE phase43_canonical_stmt; DEALLOCATE PREPARE phase43_canonical_stmt;
SET @ddl=IF((SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='orders' AND index_name='idx_orders_saas_product')=0,'CREATE INDEX idx_orders_saas_product ON orders(tenant_id,saas_product_id,status,placed_at)','SELECT 1');
PREPARE phase43_canonical_stmt FROM @ddl; EXECUTE phase43_canonical_stmt; DEALLOCATE PREPARE phase43_canonical_stmt;
SET @ddl=IF((SELECT COUNT(*) FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND table_name='orders' AND constraint_name='fk_orders_saas_product')=0,'ALTER TABLE orders ADD CONSTRAINT fk_orders_saas_product FOREIGN KEY(saas_product_id) REFERENCES saas_products(id) ON DELETE RESTRICT','SELECT 1');
PREPARE phase43_canonical_stmt FROM @ddl; EXECUTE phase43_canonical_stmt; DEALLOCATE PREPARE phase43_canonical_stmt;
SET @ddl=IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='orders' AND column_name='idempotency_key')=0,'ALTER TABLE orders ADD COLUMN idempotency_key VARCHAR(128) NULL AFTER saas_product_id','SELECT 1');
PREPARE phase43_canonical_stmt FROM @ddl; EXECUTE phase43_canonical_stmt; DEALLOCATE PREPARE phase43_canonical_stmt;
SET @ddl=IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='orders' AND column_name='request_hash')=0,'ALTER TABLE orders ADD COLUMN request_hash CHAR(64) NULL AFTER idempotency_key','SELECT 1');
PREPARE phase43_canonical_stmt FROM @ddl; EXECUTE phase43_canonical_stmt; DEALLOCATE PREPARE phase43_canonical_stmt;
SET @ddl=IF((SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='orders' AND index_name='uq_orders_product_idempotency')=0,'CREATE UNIQUE INDEX uq_orders_product_idempotency ON orders(tenant_id,saas_product_id,idempotency_key)','SELECT 1');
PREPARE phase43_canonical_stmt FROM @ddl; EXECUTE phase43_canonical_stmt; DEALLOCATE PREPARE phase43_canonical_stmt;

-- Canonical representation of additive migration 028_booking_capacity_verticals.sql.
-- Phase 4.4: explicit travel departures, hotel housekeeping and booking metadata.
-- Legacy travel rows remain unassigned; no trip/departure identity is inferred.
CREATE TABLE IF NOT EXISTS travel_trips (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 tenant_id INT UNSIGNED NOT NULL,
 product_id INT UNSIGNED NOT NULL,
 branch_id INT UNSIGNED NOT NULL DEFAULT 0,
 code VARCHAR(60) NOT NULL,
 title VARCHAR(160) NOT NULL,
 description VARCHAR(1000) NOT NULL DEFAULT '',
 status ENUM('draft','active','archived') NOT NULL DEFAULT 'draft',
 created_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_travel_trip_code(tenant_id,product_id,branch_id,code),
 KEY idx_travel_trip_scope(tenant_id,product_id,branch_id,status),
 CONSTRAINT fk_travel_trip_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
 CONSTRAINT fk_travel_trip_product FOREIGN KEY(product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
 CONSTRAINT fk_travel_trip_creator FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS travel_departures (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 tenant_id INT UNSIGNED NOT NULL,
 product_id INT UNSIGNED NOT NULL,
 branch_id INT UNSIGNED NOT NULL DEFAULT 0,
 trip_id BIGINT UNSIGNED NOT NULL,
 resource_id BIGINT UNSIGNED NOT NULL,
 code VARCHAR(60) NOT NULL,
 departure_at DATETIME NOT NULL,
 arrival_at DATETIME NOT NULL,
 capacity SMALLINT UNSIGNED NOT NULL,
 status ENUM('scheduled','closed','departed','completed','canceled') NOT NULL DEFAULT 'scheduled',
 created_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_travel_departure_code(tenant_id,product_id,branch_id,code),
 UNIQUE KEY uq_travel_departure_resource(resource_id),
 KEY idx_travel_departure_trip_time(tenant_id,product_id,branch_id,trip_id,departure_at),
 CONSTRAINT fk_travel_departure_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
 CONSTRAINT fk_travel_departure_product FOREIGN KEY(product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
 CONSTRAINT fk_travel_departure_trip FOREIGN KEY(trip_id) REFERENCES travel_trips(id) ON DELETE RESTRICT,
 CONSTRAINT fk_travel_departure_resource FOREIGN KEY(resource_id) REFERENCES resources(id) ON DELETE RESTRICT,
 CONSTRAINT fk_travel_departure_creator FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE SET NULL,
 CONSTRAINT chk_travel_departure_range CHECK(arrival_at>departure_at AND capacity>0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='travel_bookings' AND column_name='departure_id')=0,'ALTER TABLE travel_bookings ADD COLUMN departure_id BIGINT UNSIGNED NULL AFTER branch_id','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;
SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='travel_bookings' AND column_name='booking_id')=0,'ALTER TABLE travel_bookings ADD COLUMN booking_id BIGINT UNSIGNED NULL AFTER departure_id','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;
SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='travel_bookings' AND column_name='idempotency_key')=0,'ALTER TABLE travel_bookings ADD COLUMN idempotency_key VARCHAR(100) NULL AFTER booking_id','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;
SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='travel_bookings' AND column_name='request_hash')=0,'ALTER TABLE travel_bookings ADD COLUMN request_hash CHAR(64) NULL AFTER idempotency_key','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;
SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='travel_bookings' AND index_name='uq_travel_booking_idempotency')=0,'CREATE UNIQUE INDEX uq_travel_booking_idempotency ON travel_bookings(tenant_id,product_id,branch_id,idempotency_key)','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;
SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND table_name='travel_bookings' AND constraint_name='fk_travel_booking_departure')=0,'ALTER TABLE travel_bookings ADD CONSTRAINT fk_travel_booking_departure FOREIGN KEY(departure_id) REFERENCES travel_departures(id) ON DELETE RESTRICT','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;
SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND table_name='travel_bookings' AND constraint_name='fk_travel_booking_booking')=0,'ALTER TABLE travel_bookings ADD CONSTRAINT fk_travel_booking_booking FOREIGN KEY(booking_id) REFERENCES bookings(id) ON DELETE RESTRICT','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;

SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='event_bookings' AND column_name='ends_at')=0,'ALTER TABLE event_bookings ADD COLUMN ends_at DATETIME NULL AFTER event_at','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;
SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='photography_projects' AND column_name='session_duration_minutes')=0,'ALTER TABLE photography_projects ADD COLUMN session_duration_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 60 AFTER session_at','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;

CREATE TABLE IF NOT EXISTS hotel_room_housekeeping (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 tenant_id INT UNSIGNED NOT NULL,
 product_id INT UNSIGNED NOT NULL,
 branch_id INT UNSIGNED NOT NULL DEFAULT 0,
 resource_id BIGINT UNSIGNED NOT NULL,
 status ENUM('clean','dirty','cleaning','inspected','out_of_service') NOT NULL DEFAULT 'clean',
 note VARCHAR(255) NOT NULL DEFAULT '',
 updated_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_hotel_housekeeping_resource(resource_id),
 KEY idx_hotel_housekeeping_scope(tenant_id,product_id,branch_id,status),
 CONSTRAINT fk_hotel_housekeeping_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
 CONSTRAINT fk_hotel_housekeeping_product FOREIGN KEY(product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
 CONSTRAINT fk_hotel_housekeeping_resource FOREIGN KEY(resource_id) REFERENCES resources(id) ON DELETE CASCADE,
 CONSTRAINT fk_hotel_housekeeping_actor FOREIGN KEY(updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='education_classes' AND column_name='classroom_resource_id')=0,'ALTER TABLE education_classes ADD COLUMN classroom_resource_id BIGINT UNSIGNED NULL AFTER capacity','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;
SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='education_classes' AND column_name='instructor_resource_id')=0,'ALTER TABLE education_classes ADD COLUMN instructor_resource_id BIGINT UNSIGNED NULL AFTER classroom_resource_id','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;
SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='education_classes' AND column_name='booking_id')=0,'ALTER TABLE education_classes ADD COLUMN booking_id BIGINT UNSIGNED NULL AFTER instructor_resource_id','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;
SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='education_classes' AND index_name='uq_education_class_booking')=0,'CREATE UNIQUE INDEX uq_education_class_booking ON education_classes(booking_id)','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;
SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND table_name='education_classes' AND constraint_name='fk_education_classroom_resource')=0,'ALTER TABLE education_classes ADD CONSTRAINT fk_education_classroom_resource FOREIGN KEY(classroom_resource_id) REFERENCES resources(id) ON DELETE RESTRICT','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;
SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND table_name='education_classes' AND constraint_name='fk_education_instructor_resource')=0,'ALTER TABLE education_classes ADD CONSTRAINT fk_education_instructor_resource FOREIGN KEY(instructor_resource_id) REFERENCES resources(id) ON DELETE RESTRICT','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;
SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND table_name='education_classes' AND constraint_name='fk_education_class_booking')=0,'ALTER TABLE education_classes ADD CONSTRAINT fk_education_class_booking FOREIGN KEY(booking_id) REFERENCES bookings(id) ON DELETE RESTRICT','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;

SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='salon_staff' AND column_name='staff_profile_id')=0,'ALTER TABLE salon_staff ADD COLUMN staff_profile_id BIGINT UNSIGNED NULL AFTER resource_id','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;
SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='salon_staff' AND index_name='uq_salon_staff_profile')=0,'CREATE UNIQUE INDEX uq_salon_staff_profile ON salon_staff(staff_profile_id)','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;
SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND table_name='salon_staff' AND constraint_name='fk_salon_staff_profile')=0,'ALTER TABLE salon_staff ADD CONSTRAINT fk_salon_staff_profile FOREIGN KEY(staff_profile_id) REFERENCES staff_profiles(id) ON DELETE RESTRICT','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;

-- Canonical representation of additive migration 029_booking_vertical_catalogs.sql.
-- Phase 4.4 catalog contracts for bookable services, packages and hotel room profiles.
CREATE TABLE IF NOT EXISTS clinic_services (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 tenant_id INT UNSIGNED NOT NULL,
 product_id INT UNSIGNED NOT NULL,
 branch_id INT UNSIGNED NOT NULL DEFAULT 0,
 code VARCHAR(60) NOT NULL,
 name VARCHAR(160) NOT NULL,
 duration_minutes SMALLINT UNSIGNED NOT NULL,
 required_skill_key VARCHAR(80) NOT NULL DEFAULT '',
 status ENUM('active','archived') NOT NULL DEFAULT 'active',
 created_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_clinic_service_code(tenant_id,product_id,branch_id,code),
 KEY idx_clinic_service_scope(tenant_id,product_id,branch_id,status),
 CONSTRAINT fk_clinic_service_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
 CONSTRAINT fk_clinic_service_product FOREIGN KEY(product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
 CONSTRAINT fk_clinic_service_creator FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE SET NULL,
 CONSTRAINT chk_clinic_service_duration CHECK(duration_minutes BETWEEN 5 AND 480)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS veterinary_services (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 tenant_id INT UNSIGNED NOT NULL,
 product_id INT UNSIGNED NOT NULL,
 branch_id INT UNSIGNED NOT NULL DEFAULT 0,
 code VARCHAR(60) NOT NULL,
 name VARCHAR(160) NOT NULL,
 duration_minutes SMALLINT UNSIGNED NOT NULL,
 required_skill_key VARCHAR(80) NOT NULL DEFAULT '',
 status ENUM('active','archived') NOT NULL DEFAULT 'active',
 created_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_veterinary_service_code(tenant_id,product_id,branch_id,code),
 KEY idx_veterinary_service_scope(tenant_id,product_id,branch_id,status),
 CONSTRAINT fk_veterinary_service_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
 CONSTRAINT fk_veterinary_service_product FOREIGN KEY(product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
 CONSTRAINT fk_veterinary_service_creator FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE SET NULL,
 CONSTRAINT chk_veterinary_service_duration CHECK(duration_minutes BETWEEN 5 AND 480)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS event_venue_packages (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 tenant_id INT UNSIGNED NOT NULL,
 product_id INT UNSIGNED NOT NULL,
 branch_id INT UNSIGNED NOT NULL DEFAULT 0,
 code VARCHAR(60) NOT NULL,
 name VARCHAR(160) NOT NULL,
 description VARCHAR(1000) NOT NULL DEFAULT '',
 required_resource_types_json TEXT NOT NULL,
 status ENUM('active','archived') NOT NULL DEFAULT 'active',
 created_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_event_package_code(tenant_id,product_id,branch_id,code),
 KEY idx_event_package_scope(tenant_id,product_id,branch_id,status),
 CONSTRAINT fk_event_package_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
 CONSTRAINT fk_event_package_product FOREIGN KEY(product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
 CONSTRAINT fk_event_package_creator FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS photography_packages (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 tenant_id INT UNSIGNED NOT NULL,
 product_id INT UNSIGNED NOT NULL,
 branch_id INT UNSIGNED NOT NULL DEFAULT 0,
 code VARCHAR(60) NOT NULL,
 name VARCHAR(160) NOT NULL,
 description VARCHAR(1000) NOT NULL DEFAULT '',
 session_duration_minutes SMALLINT UNSIGNED NOT NULL,
 required_resource_types_json TEXT NOT NULL,
 status ENUM('active','archived') NOT NULL DEFAULT 'active',
 created_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_photography_package_code(tenant_id,product_id,branch_id,code),
 KEY idx_photography_package_scope(tenant_id,product_id,branch_id,status),
 CONSTRAINT fk_photography_package_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
 CONSTRAINT fk_photography_package_product FOREIGN KEY(product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
 CONSTRAINT fk_photography_package_creator FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE SET NULL,
 CONSTRAINT chk_photography_package_duration CHECK(session_duration_minutes BETWEEN 5 AND 720)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hotel_room_profiles (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 tenant_id INT UNSIGNED NOT NULL,
 product_id INT UNSIGNED NOT NULL,
 branch_id INT UNSIGNED NOT NULL DEFAULT 0,
 resource_id BIGINT UNSIGNED NOT NULL,
 room_type VARCHAR(80) NOT NULL,
 bed_configuration VARCHAR(120) NOT NULL DEFAULT '',
 floor_label VARCHAR(40) NOT NULL DEFAULT '',
 amenities_json TEXT NOT NULL,
 status ENUM('active','archived') NOT NULL DEFAULT 'active',
 created_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_hotel_room_profile_resource(resource_id),
 KEY idx_hotel_room_profile_scope(tenant_id,product_id,branch_id,status),
 CONSTRAINT fk_hotel_room_profile_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
 CONSTRAINT fk_hotel_room_profile_product FOREIGN KEY(product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
 CONSTRAINT fk_hotel_room_profile_resource FOREIGN KEY(resource_id) REFERENCES resources(id) ON DELETE RESTRICT,
 CONSTRAINT fk_hotel_room_profile_creator FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='clinic_appointments' AND column_name='service_id')=0,'ALTER TABLE clinic_appointments ADD COLUMN service_id BIGINT UNSIGNED NULL AFTER code','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;
SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='veterinary_appointments' AND column_name='service_id')=0,'ALTER TABLE veterinary_appointments ADD COLUMN service_id BIGINT UNSIGNED NULL AFTER code','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;
SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='event_bookings' AND column_name='package_id')=0,'ALTER TABLE event_bookings ADD COLUMN package_id BIGINT UNSIGNED NULL AFTER code','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;
SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='photography_projects' AND column_name='package_id')=0,'ALTER TABLE photography_projects ADD COLUMN package_id BIGINT UNSIGNED NULL AFTER code','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;

SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='clinic_appointments' AND index_name='idx_clinic_appointment_service')=0,'CREATE INDEX idx_clinic_appointment_service ON clinic_appointments(service_id)','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;
SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='veterinary_appointments' AND index_name='idx_veterinary_appointment_service')=0,'CREATE INDEX idx_veterinary_appointment_service ON veterinary_appointments(service_id)','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;
SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='event_bookings' AND index_name='idx_event_booking_package')=0,'CREATE INDEX idx_event_booking_package ON event_bookings(package_id)','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;
SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='photography_projects' AND index_name='idx_photography_project_package')=0,'CREATE INDEX idx_photography_project_package ON photography_projects(package_id)','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;

SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND table_name='clinic_appointments' AND constraint_name='fk_clinic_appointment_service')=0,'ALTER TABLE clinic_appointments ADD CONSTRAINT fk_clinic_appointment_service FOREIGN KEY(service_id) REFERENCES clinic_services(id) ON DELETE RESTRICT','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;
SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND table_name='veterinary_appointments' AND constraint_name='fk_veterinary_appointment_service')=0,'ALTER TABLE veterinary_appointments ADD CONSTRAINT fk_veterinary_appointment_service FOREIGN KEY(service_id) REFERENCES veterinary_services(id) ON DELETE RESTRICT','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;
SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND table_name='event_bookings' AND constraint_name='fk_event_booking_package')=0,'ALTER TABLE event_bookings ADD CONSTRAINT fk_event_booking_package FOREIGN KEY(package_id) REFERENCES event_venue_packages(id) ON DELETE RESTRICT','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;
SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND table_name='photography_projects' AND constraint_name='fk_photography_project_package')=0,'ALTER TABLE photography_projects ADD CONSTRAINT fk_photography_project_package FOREIGN KEY(package_id) REFERENCES photography_packages(id) ON DELETE RESTRICT','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;

-- Phase 4.5 typed sub-workflows (canonical schema replay).
CREATE TABLE IF NOT EXISTS industry_domain_records (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 tenant_id INT UNSIGNED NOT NULL,
 product_id INT UNSIGNED NOT NULL,
 branch_id INT UNSIGNED NOT NULL DEFAULT 0,
 industry_slug VARCHAR(40) NOT NULL,
 record_kind VARCHAR(60) NOT NULL,
 parent_record_id BIGINT UNSIGNED NULL,
 code VARCHAR(60) NOT NULL,
 title VARCHAR(180) NOT NULL,
 status VARCHAR(32) NOT NULL DEFAULT 'draft',
 capacity SMALLINT UNSIGNED NULL,
 reserved_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
 payload_json JSON NOT NULL,
 version INT UNSIGNED NOT NULL DEFAULT 1,
 created_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_industry_domain_code(tenant_id,product_id,branch_id,industry_slug,record_kind,code),
 KEY idx_industry_domain_parent(tenant_id,product_id,branch_id,industry_slug,record_kind,parent_record_id,status),
 KEY idx_industry_domain_status(tenant_id,product_id,branch_id,industry_slug,record_kind,status,created_at),
 CONSTRAINT fk_industry_domain_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
 CONSTRAINT fk_industry_domain_product FOREIGN KEY(product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
 CONSTRAINT fk_industry_domain_creator FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE SET NULL,
 CONSTRAINT chk_industry_domain_capacity CHECK(capacity IS NULL OR reserved_count<=capacity)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='gym_memberships' AND index_name='idx_gym_membership_plan')=0,'ALTER TABLE gym_memberships ADD KEY idx_gym_membership_plan(tenant_id,product_id,branch_id,plan_record_id)','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;
SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND table_name='gym_memberships' AND constraint_name='fk_gym_membership_plan')=0,'ALTER TABLE gym_memberships ADD CONSTRAINT fk_gym_membership_plan FOREIGN KEY(plan_record_id) REFERENCES industry_domain_records(id) ON DELETE RESTRICT','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;

-- Phase 4.6: SaaS Core product integration, quota contracts and truthful capability release state.
SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='subscriptions' AND index_name='idx_subscriptions_product_access')=0,'CREATE INDEX idx_subscriptions_product_access ON subscriptions(tenant_id,product_id,status,starts_at,ends_at)','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;
INSERT IGNORE INTO features(feature_key,name,value_type,description) VALUES
('core.limits.branches','حداکثر شعب','integer','Tenant-wide branch count; value must be approved in the commercial plan.'),
('core.limits.members','حداکثر اعضای کسب‌وکار','integer','Tenant-wide active membership count; value must be approved in the commercial plan.'),
('core.limits.customers','حداکثر مشتریان','integer','Product-wide CRM customer count.'),
('core.limits.staff','حداکثر نیروها','integer','Product-wide workforce profile count.'),
('core.limits.resources','حداکثر منابع','integer','Product-wide resource count.'),
('core.limits.bookings','حداکثر رزروها','integer','Product-wide booking count.'),
('core.limits.documents','حداکثر اسناد','integer','Product-wide secure document count.'),
('core.limits.notifications_monthly','سقف پیام ماهانه','integer','Product-wide monthly notification enqueue count.'),
('core.limits.inventory_items','حداکثر اقلام انبار','integer','Product-wide inventory item count.'),
('core.limits.industry_records','حداکثر رکوردهای عملیاتی','integer','Product-wide vertical and Phase 4.5 domain record count.');
-- Phase 4.6: capability-level boolean entitlements, with no plan values assumed.
INSERT IGNORE INTO features(feature_key,name,value_type,description)
SELECT CONCAT('capability.',i.slug,'.',ic.capability_key,'.enabled'),
       CONCAT('قابلیت: ',ic.name),
       'boolean',
       CONCAT('Capability entitlement for ',i.slug,':',ic.capability_key)
FROM industry_capabilities ic
JOIN industries i ON i.id=ic.industry_id
WHERE i.slug<>'other';
UPDATE industry_capabilities ic
JOIN industries i ON i.id=ic.industry_id
SET ic.entitlement_key=CONCAT('capability.',i.slug,'.',ic.capability_key,'.enabled')
WHERE i.slug<>'other' AND ic.entitlement_key IS NULL;

UPDATE industry_capabilities SET delivery_status='planned'
WHERE delivery_status='available'
AND NOT EXISTS (
 SELECT 1 FROM module_capabilities mc JOIN modules m ON m.id=mc.module_id
 WHERE mc.capability_id=industry_capabilities.id AND mc.capability_mode IN ('provides','extends') AND m.status='published'
);


-- Dashboard Forms Engine: canonical fresh-install schema for encrypted form drafts.
CREATE TABLE IF NOT EXISTS dashboard_form_drafts (
  id CHAR(32) NOT NULL,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  form_id VARCHAR(50) NOT NULL,
  schema_version SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  key_id VARCHAR(32) NOT NULL DEFAULT 'legacy',
  payload_ciphertext MEDIUMBLOB NOT NULL,
  nonce BINARY(12) NOT NULL,
  auth_tag BINARY(16) NOT NULL,
  expires_at DATETIME NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_dashboard_form_draft_owner (tenant_id,product_id,branch_id,user_id,form_id,expires_at),
  KEY idx_dashboard_form_draft_expiry (expires_at),
  CONSTRAINT fk_dashboard_form_draft_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_dashboard_form_draft_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_dashboard_form_draft_branch FOREIGN KEY (branch_id) REFERENCES branches(id) ON DELETE CASCADE,
  CONSTRAINT fk_dashboard_form_draft_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Dashboard Actions Engine: canonical fresh-install schema.
CREATE TABLE IF NOT EXISTS dashboard_action_idempotency (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 tenant_id INT UNSIGNED NOT NULL,
 product_id INT UNSIGNED NOT NULL,
 branch_id INT UNSIGNED NOT NULL,
 user_id INT UNSIGNED NOT NULL,
 action_id VARCHAR(120) NOT NULL,
 idempotency_key VARCHAR(128) NOT NULL,
 payload_hash CHAR(64) NOT NULL,
 status ENUM('processing','completed','failed') NOT NULL DEFAULT 'processing',
 result_json MEDIUMTEXT NULL,
 expires_at DATETIME NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_dashboard_action_idempotency_scope (tenant_id,product_id,branch_id,user_id,action_id,idempotency_key),
 KEY idx_dashboard_action_idempotency_expiry (expires_at),
 CONSTRAINT fk_dashboard_action_idempotency_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
 CONSTRAINT fk_dashboard_action_idempotency_product FOREIGN KEY(product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
 CONSTRAINT fk_dashboard_action_idempotency_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS dashboard_action_confirmations (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 token_hash CHAR(64) NOT NULL,
 tenant_id INT UNSIGNED NOT NULL,
 user_id INT UNSIGNED NOT NULL,
 product_id INT UNSIGNED NOT NULL,
 branch_id INT UNSIGNED NOT NULL,
 action_id VARCHAR(120) NOT NULL,
 payload_hash CHAR(64) NOT NULL,
 expires_at DATETIME NOT NULL,
 consumed_at DATETIME NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_dashboard_action_confirmation_token (token_hash),
 KEY idx_dashboard_action_confirmation_scope (tenant_id,user_id,product_id,branch_id,action_id,expires_at),
 CONSTRAINT fk_dashboard_action_confirmation_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
 CONSTRAINT fk_dashboard_action_confirmation_product FOREIGN KEY(product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
 CONSTRAINT fk_dashboard_action_confirmation_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
