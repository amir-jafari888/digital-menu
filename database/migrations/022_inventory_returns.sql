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
