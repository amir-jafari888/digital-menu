-- Phase 4.2.4: product-scoped customer profiles and explicit contact consent.
-- No cross-product identity matching or merge is introduced (ADR-004-003 remains open).

CREATE TABLE IF NOT EXISTS customer_profiles (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  display_name VARCHAR(160) NOT NULL,
  phone VARCHAR(24) NOT NULL DEFAULT '',
  email VARCHAR(190) NOT NULL DEFAULT '',
  status ENUM('active','archived') NOT NULL DEFAULT 'active',
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_customer_profile_scope (tenant_id,product_id,branch_id,status,display_name),
  KEY idx_customer_profile_phone (tenant_id,product_id,branch_id,phone),
  KEY idx_customer_profile_email (tenant_id,product_id,branch_id,email),
  CONSTRAINT fk_customer_profile_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_customer_profile_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_customer_profile_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS customer_contact_preferences (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  customer_id BIGINT UNSIGNED NOT NULL,
  channel ENUM('sms','email','whatsapp') NOT NULL,
  purpose ENUM('transactional','marketing') NOT NULL,
  is_allowed TINYINT(1) NOT NULL DEFAULT 0,
  updated_by INT UNSIGNED NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_customer_contact_preference (customer_id,channel,purpose),
  CONSTRAINT fk_customer_preference_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_customer_preference_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_customer_preference_customer FOREIGN KEY (customer_id) REFERENCES customer_profiles(id) ON DELETE CASCADE,
  CONSTRAINT fk_customer_preference_actor FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS customer_consent_events (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  customer_id BIGINT UNSIGNED NOT NULL,
  channel ENUM('sms','email','whatsapp') NOT NULL,
  purpose ENUM('transactional','marketing') NOT NULL,
  action ENUM('granted','revoked') NOT NULL,
  evidence_source VARCHAR(60) NOT NULL DEFAULT 'operator',
  actor_user_id INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_customer_consent_history (customer_id,created_at),
  CONSTRAINT fk_customer_consent_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_customer_consent_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_customer_consent_customer FOREIGN KEY (customer_id) REFERENCES customer_profiles(id) ON DELETE CASCADE,
  CONSTRAINT fk_customer_consent_actor FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @menuchi_ddl = IF(
  (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='bookings' AND column_name='customer_id')=0,
  'ALTER TABLE bookings ADD COLUMN customer_id BIGINT UNSIGNED NULL AFTER title, ADD KEY idx_bookings_customer (tenant_id,product_id,customer_id)',
  'DO 0'
);
PREPARE menuchi_stmt FROM @menuchi_ddl;
EXECUTE menuchi_stmt;
DEALLOCATE PREPARE menuchi_stmt;

INSERT IGNORE INTO features(feature_key,name,value_type) VALUES('customer_crm.enabled','Customer profiles and CRM','boolean');
INSERT IGNORE INTO modules(slug,name,version,status,manifest_json) VALUES(
 'customer-crm-engine','موتور مشتری و CRM مشترک','1.0.0','development',
 '{"schema_version":1,"type":"shared","core_constraint":"*","industries":["restaurant","cafe","salon","education","gym","clinic","apparel","real-estate","travel-agency","hotel","auto-repair","car-wash","pet-shop","veterinary","bakery","florist","laundry","cleaning","photography","event-venue","service-company"],"permissions":["customers.view","customers.manage"],"entitlements":["customer_crm.enabled"],"dependencies":[],"capabilities":[],"data":{"tables":["customer_profiles","customer_contact_preferences","customer_consent_events"],"tenant_scoped":true,"product_scoped":true,"branch_scoped":true,"cross_product_identity":false,"sensitive":false}}'
);
INSERT IGNORE INTO module_versions(module_id,version,core_constraint,manifest_json,manifest_checksum,status)
SELECT id,version,'*',manifest_json,SHA2(CAST(manifest_json AS CHAR),256),status FROM modules WHERE slug='customer-crm-engine';
INSERT IGNORE INTO permissions(slug,name) VALUES('customers.view','مشاهده مشتریان');
INSERT IGNORE INTO module_permissions(module_id,permission_id)
SELECT m.id,p.id FROM modules m JOIN permissions p ON p.slug IN ('customers.view','customers.manage')
WHERE m.slug='customer-crm-engine';
INSERT IGNORE INTO module_entitlements(module_id,feature_key,is_required)
SELECT id,'customer_crm.enabled',0 FROM modules WHERE slug='customer-crm-engine';
INSERT IGNORE INTO product_modules(product_id,module_id,is_required,version_constraint,is_enabled,config_json)
SELECT p.id,m.id,0,'^1.0.0',1,NULL FROM saas_products p
JOIN modules m ON m.slug='customer-crm-engine'
WHERE p.slug<>'menuchi-core';
INSERT IGNORE INTO industry_modules(industry_id,module_id,requirement,enabled_by_default,sort_order)
SELECT i.id,m.id,'recommended',0,90 FROM industries i
JOIN modules m ON m.slug='customer-crm-engine'
WHERE i.slug<>'other';
INSERT IGNORE INTO role_permissions(role_id,permission_id)
SELECT r.id,p.id FROM roles r JOIN permissions p
WHERE r.tenant_id IS NULL AND r.slug IN ('owner','manager')
AND p.slug IN ('customers.view','customers.manage');
INSERT IGNORE INTO role_permissions(role_id,permission_id)
SELECT r.id,p.id FROM roles r JOIN permissions p
WHERE r.tenant_id IS NULL AND r.slug='staff'
AND p.slug='customers.view';
