-- Phase 4.2.7: configurable booking workflow event to notification-template routing.
CREATE TABLE IF NOT EXISTS notification_event_routes (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 tenant_id INT UNSIGNED NOT NULL,
 product_id INT UNSIGNED NOT NULL,
 branch_id INT UNSIGNED NOT NULL DEFAULT 0,
 event_key VARCHAR(100) NOT NULL,
 aggregate_type VARCHAR(80) NOT NULL,
 action_key VARCHAR(80) NOT NULL DEFAULT '*',
 template_key VARCHAR(80) NOT NULL,
 is_active TINYINT(1) NOT NULL DEFAULT 1,
 created_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_notification_event_route(tenant_id,product_id,branch_id,event_key,aggregate_type,action_key),
 KEY idx_notification_event_route_scope(tenant_id,product_id,branch_id,is_active),
 CONSTRAINT fk_notification_event_route_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
 CONSTRAINT fk_notification_event_route_product FOREIGN KEY(product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
 CONSTRAINT fk_notification_event_route_creator FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
