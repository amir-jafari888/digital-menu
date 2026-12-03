-- Phase 4.2.5: workforce profiles, skills, shifts and availability-backed assignments.

CREATE TABLE IF NOT EXISTS staff_profiles (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  membership_id BIGINT UNSIGNED NULL,
  user_id INT UNSIGNED NULL,
  resource_id BIGINT UNSIGNED NULL,
  display_name VARCHAR(160) NOT NULL,
  job_title VARCHAR(120) NOT NULL DEFAULT '',
  employment_type ENUM('employee','contractor') NOT NULL DEFAULT 'employee',
  status ENUM('active','inactive') NOT NULL DEFAULT 'active',
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_staff_profile_membership (tenant_id,product_id,membership_id),
  UNIQUE KEY uq_staff_profile_resource (resource_id),
  KEY idx_staff_profile_scope (tenant_id,product_id,branch_id,status,display_name),
  CONSTRAINT fk_staff_profile_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_staff_profile_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_staff_profile_membership FOREIGN KEY (membership_id) REFERENCES tenant_memberships(id) ON DELETE SET NULL,
  CONSTRAINT fk_staff_profile_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_staff_profile_resource FOREIGN KEY (resource_id) REFERENCES resources(id) ON DELETE SET NULL,
  CONSTRAINT fk_staff_profile_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS staff_skills (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  staff_id BIGINT UNSIGNED NOT NULL,
  skill_key VARCHAR(80) NOT NULL,
  proficiency TINYINT UNSIGNED NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_staff_skill (staff_id,skill_key),
  CONSTRAINT fk_staff_skill_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_staff_skill_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_staff_skill_profile FOREIGN KEY (staff_id) REFERENCES staff_profiles(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS staff_shifts (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  staff_id BIGINT UNSIGNED NOT NULL,
  weekday TINYINT UNSIGNED NOT NULL,
  opens_at TIME NOT NULL,
  closes_at TIME NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_staff_shift_window (staff_id,weekday,opens_at,closes_at),
  CONSTRAINT fk_staff_shift_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_staff_shift_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_staff_shift_profile FOREIGN KEY (staff_id) REFERENCES staff_profiles(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS staff_time_off (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  staff_id BIGINT UNSIGNED NOT NULL,
  starts_at DATETIME NOT NULL,
  ends_at DATETIME NOT NULL,
  reason VARCHAR(255) NOT NULL DEFAULT '',
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_staff_time_off_overlap (staff_id,starts_at,ends_at),
  CONSTRAINT fk_staff_time_off_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_staff_time_off_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_staff_time_off_profile FOREIGN KEY (staff_id) REFERENCES staff_profiles(id) ON DELETE CASCADE,
  CONSTRAINT fk_staff_time_off_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS staff_assignments (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  staff_id BIGINT UNSIGNED NOT NULL,
  booking_id BIGINT UNSIGNED NOT NULL,
  reference_type VARCHAR(40) NOT NULL,
  reference_id BIGINT UNSIGNED NOT NULL,
  status ENUM('assigned','completed','canceled') NOT NULL DEFAULT 'assigned',
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_staff_assignment_reference (tenant_id,product_id,reference_type,reference_id,staff_id),
  UNIQUE KEY uq_staff_assignment_booking (booking_id),
  KEY idx_staff_assignment_scope (tenant_id,product_id,branch_id,staff_id,status),
  CONSTRAINT fk_staff_assignment_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_staff_assignment_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_staff_assignment_profile FOREIGN KEY (staff_id) REFERENCES staff_profiles(id) ON DELETE RESTRICT,
  CONSTRAINT fk_staff_assignment_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE RESTRICT,
  CONSTRAINT fk_staff_assignment_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO features(feature_key,name,value_type) VALUES('staff_workforce.enabled','Staff workforce and scheduling','boolean');
INSERT IGNORE INTO modules(slug,name,version,status,manifest_json) VALUES(
 'staff-workforce-engine','موتور نیروی انسانی و تخصیص کار','1.0.0','development',
 '{"schema_version":1,"type":"shared","core_constraint":"*","industries":["restaurant","cafe","salon","education","gym","clinic","apparel","real-estate","travel-agency","hotel","auto-repair","car-wash","pet-shop","veterinary","bakery","florist","laundry","cleaning","photography","event-venue","service-company"],"permissions":["workforce.view","workforce.manage","workforce.assignments.manage"],"entitlements":["staff_workforce.enabled"],"dependencies":[],"capabilities":[],"data":{"tables":["staff_profiles","staff_skills","staff_shifts","staff_time_off","staff_assignments"],"tenant_scoped":true,"product_scoped":true,"branch_scoped":true,"sensitive":false}}'
);
INSERT IGNORE INTO module_versions(module_id,version,core_constraint,manifest_json,manifest_checksum,status)
SELECT id,version,'*',manifest_json,SHA2(CAST(manifest_json AS CHAR),256),status FROM modules WHERE slug='staff-workforce-engine';
INSERT IGNORE INTO permissions(slug,name) VALUES
('workforce.view','مشاهده نیروی انسانی'),('workforce.manage','مدیریت نیروی انسانی'),('workforce.assignments.manage','تخصیص نیروی انسانی');
INSERT IGNORE INTO module_permissions(module_id,permission_id)
SELECT m.id,p.id FROM modules m JOIN permissions p ON p.slug IN ('workforce.view','workforce.manage','workforce.assignments.manage')
WHERE m.slug='staff-workforce-engine';
INSERT IGNORE INTO module_entitlements(module_id,feature_key,is_required)
SELECT id,'staff_workforce.enabled',0 FROM modules WHERE slug='staff-workforce-engine';
INSERT IGNORE INTO product_modules(product_id,module_id,is_required,version_constraint,is_enabled,config_json)
SELECT p.id,m.id,0,'^1.0.0',1,NULL FROM saas_products p
JOIN modules m ON m.slug='staff-workforce-engine'
WHERE p.slug<>'menuchi-core';
INSERT IGNORE INTO industry_modules(industry_id,module_id,requirement,enabled_by_default,sort_order)
SELECT i.id,m.id,'recommended',0,100 FROM industries i
JOIN modules m ON m.slug='staff-workforce-engine'
WHERE i.slug<>'other';
INSERT IGNORE INTO role_permissions(role_id,permission_id)
SELECT r.id,p.id FROM roles r JOIN permissions p
WHERE r.tenant_id IS NULL AND r.slug IN ('owner','manager')
AND p.slug IN ('workforce.view','workforce.manage','workforce.assignments.manage');
INSERT IGNORE INTO role_permissions(role_id,permission_id)
SELECT r.id,p.id FROM roles r JOIN permissions p
WHERE r.tenant_id IS NULL AND r.slug='staff'
AND p.slug IN ('workforce.view','workforce.assignments.manage');
