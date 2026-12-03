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

SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='gym_memberships' AND column_name='plan_record_id')=0,'ALTER TABLE gym_memberships ADD COLUMN plan_record_id BIGINT UNSIGNED NULL AFTER plan_name','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;
SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='gym_memberships' AND index_name='idx_gym_membership_plan')=0,'ALTER TABLE gym_memberships ADD KEY idx_gym_membership_plan(tenant_id,product_id,branch_id,plan_record_id)','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;
SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND table_name='gym_memberships' AND constraint_name='fk_gym_membership_plan')=0,'ALTER TABLE gym_memberships ADD CONSTRAINT fk_gym_membership_plan FOREIGN KEY(plan_record_id) REFERENCES industry_domain_records(id) ON DELETE RESTRICT','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;
