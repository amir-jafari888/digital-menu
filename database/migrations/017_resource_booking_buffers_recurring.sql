-- Phase 4.2.2/4.2.3: resource buffers and atomic recurring booking series.
CREATE TABLE IF NOT EXISTS resource_booking_policies (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 tenant_id INT UNSIGNED NOT NULL,
 product_id INT UNSIGNED NOT NULL,
 resource_id BIGINT UNSIGNED NOT NULL,
 buffer_before_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 0,
 buffer_after_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 0,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_resource_booking_policy(resource_id),
 KEY idx_resource_booking_policy_scope(tenant_id,product_id,resource_id),
 CONSTRAINT fk_resource_booking_policy_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
 CONSTRAINT fk_resource_booking_policy_product FOREIGN KEY(product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
 CONSTRAINT fk_resource_booking_policy_resource FOREIGN KEY(resource_id) REFERENCES resources(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS booking_recurrence_groups (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 tenant_id INT UNSIGNED NOT NULL,
 product_id INT UNSIGNED NOT NULL,
 branch_id INT UNSIGNED NOT NULL DEFAULT 0,
 series_key VARCHAR(80) NOT NULL,
 frequency ENUM('daily','weekly') NOT NULL,
 interval_count TINYINT UNSIGNED NOT NULL,
 occurrence_count TINYINT UNSIGNED NOT NULL,
 payload_hash CHAR(64) NOT NULL,
 created_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_booking_recurrence_series(tenant_id,product_id,branch_id,series_key),
 KEY idx_booking_recurrence_scope(tenant_id,product_id,branch_id,created_at),
 CONSTRAINT fk_booking_recurrence_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
 CONSTRAINT fk_booking_recurrence_product FOREIGN KEY(product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
 CONSTRAINT fk_booking_recurrence_creator FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS booking_recurrence_instances (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 tenant_id INT UNSIGNED NOT NULL,
 product_id INT UNSIGNED NOT NULL,
 branch_id INT UNSIGNED NOT NULL DEFAULT 0,
 group_id BIGINT UNSIGNED NOT NULL,
 booking_id BIGINT UNSIGNED NOT NULL,
 occurrence_index TINYINT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_booking_recurrence_instance(group_id,occurrence_index),
 UNIQUE KEY uq_booking_recurrence_booking(booking_id),
 KEY idx_booking_recurrence_instance_scope(tenant_id,product_id,branch_id,group_id),
 CONSTRAINT fk_booking_recurrence_instance_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
 CONSTRAINT fk_booking_recurrence_instance_product FOREIGN KEY(product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
 CONSTRAINT fk_booking_recurrence_instance_group FOREIGN KEY(group_id) REFERENCES booking_recurrence_groups(id) ON DELETE CASCADE,
 CONSTRAINT fk_booking_recurrence_instance_booking FOREIGN KEY(booking_id) REFERENCES bookings(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
