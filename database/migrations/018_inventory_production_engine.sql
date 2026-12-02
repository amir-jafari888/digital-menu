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
