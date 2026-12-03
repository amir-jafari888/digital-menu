-- Phase 4.5 typed sub-workflows for gym, real estate and field-service verticals.
-- Additive tenant/product/branch scoped records; no legal or financial policy is inferred.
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
