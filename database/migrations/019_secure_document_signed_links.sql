-- Phase 4.2.8: expiring, single-use signed download links for private documents.
ALTER TABLE secure_document_access_events MODIFY action ENUM('uploaded','viewed','downloaded','deleted','shared','signed_downloaded') NOT NULL;

CREATE TABLE IF NOT EXISTS secure_document_download_tokens (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 tenant_id INT UNSIGNED NOT NULL,
 product_id INT UNSIGNED NOT NULL,
 branch_id INT UNSIGNED NOT NULL DEFAULT 0,
 document_id BIGINT UNSIGNED NOT NULL,
 token_hash CHAR(64) NOT NULL,
 expires_at DATETIME NOT NULL,
 used_at DATETIME NULL,
 created_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_secure_document_token_hash(token_hash),
 KEY idx_secure_document_token_expiry(expires_at,used_at),
 KEY idx_secure_document_token_scope(tenant_id,product_id,branch_id,document_id),
 CONSTRAINT fk_secure_document_token_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
 CONSTRAINT fk_secure_document_token_product FOREIGN KEY(product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
 CONSTRAINT fk_secure_document_token_document FOREIGN KEY(document_id) REFERENCES secure_documents(id) ON DELETE CASCADE,
 CONSTRAINT fk_secure_document_token_creator FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
