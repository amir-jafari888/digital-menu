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
