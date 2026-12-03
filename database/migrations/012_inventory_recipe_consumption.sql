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
