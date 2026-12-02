-- Phase 4.2.9: immutable workflow history, domain-event outbox and safe operational reporting.

CREATE TABLE IF NOT EXISTS workflow_event_history (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  subject_type VARCHAR(80) NOT NULL,
  subject_id BIGINT UNSIGNED NOT NULL,
  action_key VARCHAR(80) NOT NULL,
  from_state VARCHAR(40) NOT NULL DEFAULT '',
  to_state VARCHAR(40) NOT NULL DEFAULT '',
  reason VARCHAR(500) NOT NULL DEFAULT '',
  metadata_json JSON NULL,
  actor_user_id INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_workflow_history_subject (tenant_id,product_id,branch_id,subject_type,subject_id,created_at),
  KEY idx_workflow_history_scope (tenant_id,product_id,branch_id,created_at),
  CONSTRAINT fk_workflow_history_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_workflow_history_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_workflow_history_actor FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS domain_event_outbox (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  event_key VARCHAR(100) NOT NULL,
  aggregate_type VARCHAR(80) NOT NULL,
  aggregate_id BIGINT UNSIGNED NOT NULL,
  idempotency_key VARCHAR(120) NOT NULL,
  payload_json JSON NOT NULL,
  status ENUM('pending','processing','published','retry','dead') NOT NULL DEFAULT 'pending',
  attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  next_attempt_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  locked_at DATETIME NULL,
  published_at DATETIME NULL,
  last_error VARCHAR(500) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_domain_event_idempotency (tenant_id,product_id,idempotency_key),
  KEY idx_domain_event_claim (status,next_attempt_at,id),
  KEY idx_domain_event_aggregate (tenant_id,product_id,aggregate_type,aggregate_id,created_at),
  CONSTRAINT fk_domain_event_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_domain_event_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS reporting_snapshots (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  metric_key VARCHAR(100) NOT NULL,
  period_start DATETIME NOT NULL,
  period_end DATETIME NOT NULL,
  dimensions_json JSON NULL,
  value_json JSON NOT NULL,
  source_watermark BIGINT UNSIGNED NOT NULL DEFAULT 0,
  generated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_reporting_snapshot (tenant_id,product_id,branch_id,metric_key,period_start,period_end),
  KEY idx_reporting_snapshot_scope (tenant_id,product_id,branch_id,period_end),
  CONSTRAINT fk_reporting_snapshot_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_reporting_snapshot_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO features(feature_key,name,value_type) VALUES('workflow_reporting.enabled','Workflow history and operational reporting','boolean');
INSERT IGNORE INTO modules(slug,name,version,status,manifest_json) VALUES(
 'workflow-reporting-engine','موتور گردش‌کار و گزارش عملیاتی','1.0.0','development',
 '{"schema_version":1,"type":"shared","core_constraint":"*","industries":["restaurant","cafe","salon","education","gym","clinic","apparel","real-estate","travel-agency","hotel","auto-repair","car-wash","pet-shop","veterinary","bakery","florist","laundry","cleaning","photography","event-venue","service-company"],"permissions":["workflow.view","workflow.manage","reports.view"],"entitlements":["workflow_reporting.enabled"],"dependencies":[],"capabilities":[],"data":{"tables":["workflow_event_history","domain_event_outbox","reporting_snapshots"],"tenant_scoped":true,"product_scoped":true,"branch_scoped":true,"reporting_financial_metrics":false,"sensitive":false}}'
);
INSERT IGNORE INTO module_versions(module_id,version,core_constraint,manifest_json,manifest_checksum,status)
SELECT id,version,'*',manifest_json,SHA2(CAST(manifest_json AS CHAR),256),status FROM modules WHERE slug='workflow-reporting-engine';
INSERT IGNORE INTO permissions(slug,name) VALUES('workflow.view','مشاهده تاریخچه گردش‌کار'),('workflow.manage','مدیریت گردش‌کار');
INSERT IGNORE INTO module_permissions(module_id,permission_id)
SELECT m.id,p.id FROM modules m JOIN permissions p ON p.slug IN ('workflow.view','workflow.manage','reports.view')
WHERE m.slug='workflow-reporting-engine';
INSERT IGNORE INTO module_entitlements(module_id,feature_key,is_required)
SELECT id,'workflow_reporting.enabled',0 FROM modules WHERE slug='workflow-reporting-engine';
INSERT IGNORE INTO product_modules(product_id,module_id,is_required,version_constraint,is_enabled,config_json)
SELECT p.id,m.id,0,'^1.0.0',1,NULL FROM saas_products p
JOIN modules m ON m.slug='workflow-reporting-engine'
WHERE p.slug<>'menuchi-core';
INSERT IGNORE INTO industry_modules(industry_id,module_id,requirement,enabled_by_default,sort_order)
SELECT i.id,m.id,'recommended',0,120 FROM industries i
JOIN modules m ON m.slug='workflow-reporting-engine'
WHERE i.slug<>'other';
INSERT IGNORE INTO role_permissions(role_id,permission_id)
SELECT r.id,p.id FROM roles r JOIN permissions p
WHERE r.tenant_id IS NULL AND r.slug IN ('owner','manager')
AND p.slug IN ('workflow.view','workflow.manage','reports.view');
INSERT IGNORE INTO role_permissions(role_id,permission_id)
SELECT r.id,p.id FROM roles r JOIN permissions p
WHERE r.tenant_id IS NULL AND r.slug='staff'
AND p.slug IN ('workflow.view','reports.view');
