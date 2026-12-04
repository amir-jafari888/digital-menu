-- Dashboard Forms Engine: encrypted, owner-scoped drafts with explicit expiry.
CREATE TABLE IF NOT EXISTS dashboard_form_drafts (
  id CHAR(32) NOT NULL,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  form_id VARCHAR(50) NOT NULL,
  schema_version SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  payload_ciphertext MEDIUMBLOB NOT NULL,
  nonce BINARY(12) NOT NULL,
  auth_tag BINARY(16) NOT NULL,
  expires_at DATETIME NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_dashboard_form_draft_owner (tenant_id,product_id,branch_id,user_id,form_id,expires_at),
  KEY idx_dashboard_form_draft_expiry (expires_at),
  CONSTRAINT fk_dashboard_form_draft_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_dashboard_form_draft_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_dashboard_form_draft_branch FOREIGN KEY (branch_id) REFERENCES branches(id) ON DELETE CASCADE,
  CONSTRAINT fk_dashboard_form_draft_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
