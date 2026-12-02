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

-- One SKU may exist in multiple warehouses inside the same branch.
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


SET @menuchi_ddl = IF(
  (SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='inventory_items' AND index_name='idx_inventory_items_warehouse')=0,
  'CREATE INDEX idx_inventory_items_warehouse ON inventory_items(tenant_id,product_id,branch_id,warehouse_id,is_active)',
  'DO 0'
);
PREPARE menuchi_stmt FROM @menuchi_ddl;
EXECUTE menuchi_stmt;
DEALLOCATE PREPARE menuchi_stmt;

-- Enforce that every stock item belongs to a warehouse in the exact same scope.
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
