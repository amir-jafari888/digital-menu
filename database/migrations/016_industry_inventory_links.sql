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
