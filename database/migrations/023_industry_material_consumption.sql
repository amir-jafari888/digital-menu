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
