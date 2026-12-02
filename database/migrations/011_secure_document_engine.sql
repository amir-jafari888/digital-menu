-- Phase 4.2.8: private document metadata and versioning.
-- File bytes are stored only when PRIVATE_STORAGE_PATH points outside the web root.
-- Retention and automatic physical deletion remain blocked by ADR-004-004.

CREATE TABLE IF NOT EXISTS secure_documents (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  subject_type VARCHAR(80) NOT NULL,
  subject_id BIGINT UNSIGNED NOT NULL,
  previous_version_id BIGINT UNSIGNED NULL,
  version_number INT UNSIGNED NOT NULL DEFAULT 1,
  storage_key CHAR(64) NOT NULL,
  original_name VARCHAR(255) NOT NULL,
  mime_type VARCHAR(100) NOT NULL,
  byte_size BIGINT UNSIGNED NOT NULL,
  sha256 CHAR(64) NOT NULL,
  status ENUM('active','deleted') NOT NULL DEFAULT 'active',
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  deleted_at DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_secure_document_storage_key (storage_key),
  UNIQUE KEY uq_secure_document_version (tenant_id,product_id,branch_id,subject_type,subject_id,version_number),
  KEY idx_secure_document_subject (tenant_id,product_id,branch_id,subject_type,subject_id,status),
  CONSTRAINT fk_secure_document_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_secure_document_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_secure_document_previous FOREIGN KEY (previous_version_id) REFERENCES secure_documents(id) ON DELETE SET NULL,
  CONSTRAINT fk_secure_document_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS secure_document_access_events (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  document_id BIGINT UNSIGNED NOT NULL,
  action ENUM('uploaded','viewed','downloaded','deleted') NOT NULL,
  actor_user_id INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_secure_document_access (document_id,created_at),
  CONSTRAINT fk_secure_document_access_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_secure_document_access_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_secure_document_access_document FOREIGN KEY (document_id) REFERENCES secure_documents(id) ON DELETE CASCADE,
  CONSTRAINT fk_secure_document_access_actor FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO features(feature_key,name,value_type) VALUES('secure_documents.enabled','Private document storage','boolean');
INSERT IGNORE INTO modules(slug,name,version,status,manifest_json) VALUES(
 'secure-document-engine','موتور اسناد خصوصی و نسخه‌بندی','1.0.0','development',
 '{"schema_version":1,"type":"shared","core_constraint":"*","industries":["restaurant","cafe","salon","education","gym","apparel","real-estate","travel-agency","hotel","auto-repair","car-wash","pet-shop","bakery","florist","laundry","cleaning","photography","event-venue","service-company"],"permissions":["documents.view","documents.manage"],"entitlements":["secure_documents.enabled"],"dependencies":[],"capabilities":[],"data":{"tables":["secure_documents","secure_document_access_events"],"tenant_scoped":true,"product_scoped":true,"branch_scoped":true,"private_storage_required":true,"clinical_data":false,"sensitive":false}}'
);
INSERT IGNORE INTO module_versions(module_id,version,core_constraint,manifest_json,manifest_checksum,status)
SELECT id,version,'*',manifest_json,SHA2(CAST(manifest_json AS CHAR),256),status FROM modules WHERE slug='secure-document-engine';
INSERT IGNORE INTO permissions(slug,name) VALUES('documents.view','مشاهده اسناد خصوصی'),('documents.manage','مدیریت اسناد خصوصی');
INSERT IGNORE INTO module_permissions(module_id,permission_id)
SELECT m.id,p.id FROM modules m JOIN permissions p ON p.slug IN ('documents.view','documents.manage')
WHERE m.slug='secure-document-engine';
INSERT IGNORE INTO module_entitlements(module_id,feature_key,is_required)
SELECT id,'secure_documents.enabled',0 FROM modules WHERE slug='secure-document-engine';
INSERT IGNORE INTO product_modules(product_id,module_id,is_required,version_constraint,is_enabled,config_json)
SELECT p.id,m.id,0,'^1.0.0',1,NULL FROM saas_products p
JOIN modules m ON m.slug='secure-document-engine'
JOIN industries i ON i.id=p.industry_id
WHERE i.slug NOT IN ('clinic','veterinary','other');
INSERT IGNORE INTO industry_modules(industry_id,module_id,requirement,enabled_by_default,sort_order)
SELECT i.id,m.id,'recommended',0,130 FROM industries i
JOIN modules m ON m.slug='secure-document-engine'
WHERE i.slug NOT IN ('clinic','veterinary','other');
INSERT IGNORE INTO role_permissions(role_id,permission_id)
SELECT r.id,p.id FROM roles r JOIN permissions p
WHERE r.tenant_id IS NULL AND r.slug IN ('owner','manager')
AND p.slug IN ('documents.view','documents.manage');
INSERT IGNORE INTO role_permissions(role_id,permission_id)
SELECT r.id,p.id FROM roles r JOIN permissions p
WHERE r.tenant_id IS NULL AND r.slug='staff'
AND p.slug='documents.view';
