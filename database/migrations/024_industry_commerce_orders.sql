-- Phase 4.3: product-scoped commerce orders and inventory-backed returns for Apparel and Pet Shop.
-- Price is retained only as a catalog snapshot; no tax, discount, payment or settlement semantics are inferred.
CREATE TABLE IF NOT EXISTS industry_commerce_orders (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 tenant_id INT UNSIGNED NOT NULL,
 product_id INT UNSIGNED NOT NULL,
 branch_id INT UNSIGNED NOT NULL DEFAULT 0,
 industry_slug VARCHAR(40) NOT NULL,
 code VARCHAR(60) NOT NULL,
 status ENUM('draft','confirmed','fulfilled','partially_returned','returned','canceled') NOT NULL DEFAULT 'draft',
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
