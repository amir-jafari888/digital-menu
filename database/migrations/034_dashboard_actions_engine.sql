-- Dashboard Actions Engine: scoped idempotency and one-time confirmation.
CREATE TABLE IF NOT EXISTS dashboard_action_idempotency (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 tenant_id INT UNSIGNED NOT NULL,
 product_id INT UNSIGNED NOT NULL,
 branch_id INT UNSIGNED NOT NULL,
 user_id INT UNSIGNED NOT NULL,
 action_id VARCHAR(120) NOT NULL,
 idempotency_key VARCHAR(128) NOT NULL,
 payload_hash CHAR(64) NOT NULL,
 status ENUM('processing','completed','failed') NOT NULL DEFAULT 'processing',
 result_json MEDIUMTEXT NULL,
 expires_at DATETIME NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_dashboard_action_idempotency_scope (tenant_id,product_id,action_id,idempotency_key),
 KEY idx_dashboard_action_idempotency_expiry (expires_at),
 CONSTRAINT fk_dashboard_action_idempotency_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
 CONSTRAINT fk_dashboard_action_idempotency_product FOREIGN KEY(product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
 CONSTRAINT fk_dashboard_action_idempotency_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS dashboard_action_confirmations (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 token_hash CHAR(64) NOT NULL,
 tenant_id INT UNSIGNED NOT NULL,
 user_id INT UNSIGNED NOT NULL,
 product_id INT UNSIGNED NOT NULL,
 branch_id INT UNSIGNED NOT NULL,
 action_id VARCHAR(120) NOT NULL,
 payload_hash CHAR(64) NOT NULL,
 expires_at DATETIME NOT NULL,
 consumed_at DATETIME NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_dashboard_action_confirmation_token (token_hash),
 KEY idx_dashboard_action_confirmation_scope (tenant_id,user_id,product_id,branch_id,action_id,expires_at),
 CONSTRAINT fk_dashboard_action_confirmation_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
 CONSTRAINT fk_dashboard_action_confirmation_product FOREIGN KEY(product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
 CONSTRAINT fk_dashboard_action_confirmation_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
