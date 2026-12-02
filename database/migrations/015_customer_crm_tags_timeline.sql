-- Phase 4.2.4: branch-scoped CRM tags and append-only customer interaction timeline.
-- No identity matching, automatic merge, clinical content or message-body storage is introduced.

CREATE TABLE IF NOT EXISTS customer_tags (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  slug VARCHAR(40) NOT NULL,
  label VARCHAR(80) NOT NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_customer_tag_scope_slug (tenant_id,product_id,branch_id,slug),
  KEY idx_customer_tag_scope (tenant_id,product_id,branch_id,label),
  CONSTRAINT fk_customer_tag_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_customer_tag_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_customer_tag_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS customer_tag_assignments (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  customer_id BIGINT UNSIGNED NOT NULL,
  tag_id BIGINT UNSIGNED NOT NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_customer_tag_assignment (customer_id,tag_id),
  KEY idx_customer_tag_assignment_scope (tenant_id,product_id,branch_id,tag_id,customer_id),
  CONSTRAINT fk_customer_tag_assignment_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_customer_tag_assignment_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_customer_tag_assignment_customer FOREIGN KEY (customer_id) REFERENCES customer_profiles(id) ON DELETE CASCADE,
  CONSTRAINT fk_customer_tag_assignment_tag FOREIGN KEY (tag_id) REFERENCES customer_tags(id) ON DELETE CASCADE,
  CONSTRAINT fk_customer_tag_assignment_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS customer_interactions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  customer_id BIGINT UNSIGNED NOT NULL,
  interaction_type ENUM('note','call','meeting','email','sms','booking','order','support','status_change') NOT NULL,
  subject_type VARCHAR(40) NULL,
  subject_id BIGINT UNSIGNED NULL,
  summary VARCHAR(500) NOT NULL,
  idempotency_key VARCHAR(100) NULL,
  actor_user_id INT UNSIGNED NULL,
  occurred_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_customer_interaction_idempotency (tenant_id,product_id,branch_id,idempotency_key),
  KEY idx_customer_interaction_timeline (tenant_id,product_id,branch_id,customer_id,occurred_at,id),
  CONSTRAINT fk_customer_interaction_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_customer_interaction_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_customer_interaction_customer FOREIGN KEY (customer_id) REFERENCES customer_profiles(id) ON DELETE CASCADE,
  CONSTRAINT fk_customer_interaction_actor FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
