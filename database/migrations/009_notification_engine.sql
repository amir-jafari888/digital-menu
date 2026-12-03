-- Phase 4.2.7: consent-gated notification templates and transactional outbox.
-- Delivery adapters and provider credentials are intentionally not configured here.

CREATE TABLE IF NOT EXISTS notification_templates (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  template_key VARCHAR(80) NOT NULL,
  channel ENUM('sms','email','whatsapp') NOT NULL,
  purpose ENUM('transactional','marketing') NOT NULL,
  locale VARCHAR(12) NOT NULL DEFAULT 'fa-IR',
  subject_template VARCHAR(200) NOT NULL DEFAULT '',
  body_template TEXT NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_notification_template (tenant_id,product_id,template_key,channel,locale),
  KEY idx_notification_template_scope (tenant_id,product_id,is_active,purpose),
  CONSTRAINT fk_notification_template_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_notification_template_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_notification_template_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS notification_outbox (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  customer_id BIGINT UNSIGNED NOT NULL,
  template_id BIGINT UNSIGNED NOT NULL,
  channel ENUM('sms','email','whatsapp') NOT NULL,
  purpose ENUM('transactional','marketing') NOT NULL,
  payload_json JSON NOT NULL,
  rendered_subject VARCHAR(200) NOT NULL DEFAULT '',
  rendered_body TEXT NOT NULL,
  idempotency_key VARCHAR(100) NOT NULL,
  status ENUM('pending','processing','retry','sent','dead') NOT NULL DEFAULT 'pending',
  attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  next_attempt_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  locked_at DATETIME NULL,
  sent_at DATETIME NULL,
  last_error VARCHAR(500) NOT NULL DEFAULT '',
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_notification_outbox_idempotency (tenant_id,product_id,idempotency_key),
  KEY idx_notification_outbox_claim (status,next_attempt_at,id),
  KEY idx_notification_outbox_scope (tenant_id,product_id,branch_id,status,created_at),
  CONSTRAINT fk_notification_outbox_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_notification_outbox_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_notification_outbox_customer FOREIGN KEY (customer_id) REFERENCES customer_profiles(id) ON DELETE RESTRICT,
  CONSTRAINT fk_notification_outbox_template FOREIGN KEY (template_id) REFERENCES notification_templates(id) ON DELETE RESTRICT,
  CONSTRAINT fk_notification_outbox_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS notification_delivery_events (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  notification_id BIGINT UNSIGNED NOT NULL,
  event_type ENUM('claimed','sent','retry_scheduled','dead','consent_blocked') NOT NULL,
  detail VARCHAR(500) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_notification_delivery_history (notification_id,created_at),
  CONSTRAINT fk_notification_delivery_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_notification_delivery_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_notification_delivery_outbox FOREIGN KEY (notification_id) REFERENCES notification_outbox(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO features(feature_key,name,value_type) VALUES('notifications.enabled','Notification queue','boolean');
INSERT IGNORE INTO modules(slug,name,version,status,manifest_json) VALUES(
 'notification-engine','موتور اعلان و صف ارسال مشترک','1.0.0','development',
 '{"schema_version":1,"type":"shared","core_constraint":"*","industries":["restaurant","cafe","salon","education","gym","clinic","apparel","real-estate","travel-agency","hotel","auto-repair","car-wash","pet-shop","veterinary","bakery","florist","laundry","cleaning","photography","event-venue","service-company"],"permissions":["notifications.view","notifications.manage"],"entitlements":["notifications.enabled"],"dependencies":[],"capabilities":[],"data":{"tables":["notification_templates","notification_outbox","notification_delivery_events"],"tenant_scoped":true,"product_scoped":true,"branch_scoped":true,"consent_required":true,"sensitive":false}}'
);
INSERT IGNORE INTO module_versions(module_id,version,core_constraint,manifest_json,manifest_checksum,status)
SELECT id,version,'*',manifest_json,SHA2(CAST(manifest_json AS CHAR),256),status FROM modules WHERE slug='notification-engine';
INSERT IGNORE INTO permissions(slug,name) VALUES('notifications.view','مشاهده اعلان‌ها'),('notifications.manage','مدیریت اعلان‌ها');
INSERT IGNORE INTO module_permissions(module_id,permission_id)
SELECT m.id,p.id FROM modules m JOIN permissions p ON p.slug IN ('notifications.view','notifications.manage')
WHERE m.slug='notification-engine';
INSERT IGNORE INTO module_entitlements(module_id,feature_key,is_required)
SELECT id,'notifications.enabled',0 FROM modules WHERE slug='notification-engine';
INSERT IGNORE INTO product_modules(product_id,module_id,is_required,version_constraint,is_enabled,config_json)
SELECT p.id,m.id,0,'^1.0.0',1,NULL FROM saas_products p
JOIN modules m ON m.slug='notification-engine'
WHERE p.slug<>'menuchi-core';
INSERT IGNORE INTO industry_modules(industry_id,module_id,requirement,enabled_by_default,sort_order)
SELECT i.id,m.id,'recommended',0,110 FROM industries i
JOIN modules m ON m.slug='notification-engine'
WHERE i.slug<>'other';
INSERT IGNORE INTO role_permissions(role_id,permission_id)
SELECT r.id,p.id FROM roles r JOIN permissions p
WHERE r.tenant_id IS NULL AND r.slug IN ('owner','manager')
AND p.slug IN ('notifications.view','notifications.manage');
INSERT IGNORE INTO role_permissions(role_id,permission_id)
SELECT r.id,p.id FROM roles r JOIN permissions p
WHERE r.tenant_id IS NULL AND r.slug='staff'
AND p.slug='notifications.view';
