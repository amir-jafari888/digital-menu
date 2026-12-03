-- Phase 4: first operational industry modules and shared inventory ledger.
-- Additive and tenant/product scoped. No destructive DDL or live-data rewrite.
-- Existing hospitality records gain an explicit branch scope; legacy rows stay at branch_id=0.
SET @menuchi_ddl = IF(
    (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='dining_tables' AND column_name='branch_id')=0,
    'ALTER TABLE dining_tables ADD COLUMN branch_id INT UNSIGNED NOT NULL DEFAULT 0 AFTER tenant_id',
    'DO 0'
);
PREPARE menuchi_stmt FROM @menuchi_ddl;
EXECUTE menuchi_stmt;
DEALLOCATE PREPARE menuchi_stmt;

SET @menuchi_ddl = IF(
    (SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='dining_tables' AND index_name='uq_tables_branch_label')=0,
    'ALTER TABLE dining_tables DROP INDEX uq_tables_label, ADD UNIQUE KEY uq_tables_branch_label(tenant_id,branch_id,label)',
    'DO 0'
);
PREPARE menuchi_stmt FROM @menuchi_ddl;
EXECUTE menuchi_stmt;
DEALLOCATE PREPARE menuchi_stmt;

SET @menuchi_ddl = IF(
    (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='orders' AND column_name='branch_id')=0,
    'ALTER TABLE orders ADD COLUMN branch_id INT UNSIGNED NOT NULL DEFAULT 0 AFTER tenant_id',
    'DO 0'
);
PREPARE menuchi_stmt FROM @menuchi_ddl;
EXECUTE menuchi_stmt;
DEALLOCATE PREPARE menuchi_stmt;

SET @menuchi_ddl = IF(
    (SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='orders' AND index_name='idx_orders_tenant_branch_status')=0,
    'CREATE INDEX idx_orders_tenant_branch_status ON orders(tenant_id,branch_id,status,placed_at)',
    'DO 0'
);
PREPARE menuchi_stmt FROM @menuchi_ddl;
EXECUTE menuchi_stmt;
DEALLOCATE PREPARE menuchi_stmt;

CREATE TABLE IF NOT EXISTS inventory_items (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id INT UNSIGNED NOT NULL,
    product_id INT UNSIGNED NOT NULL,
    branch_id INT UNSIGNED NOT NULL DEFAULT 0,
    sku VARCHAR(80) NOT NULL,
    name VARCHAR(160) NOT NULL,
    unit VARCHAR(24) NOT NULL DEFAULT 'unit',
    quantity_on_hand DECIMAL(14,3) NOT NULL DEFAULT 0,
    reorder_level DECIMAL(14,3) NOT NULL DEFAULT 0,
    unit_cost DECIMAL(14,2) NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_inventory_item_sku (tenant_id, product_id, branch_id, sku),
    KEY idx_inventory_items_scope (tenant_id, product_id, branch_id, is_active),
    CONSTRAINT fk_inventory_items_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
    CONSTRAINT fk_inventory_items_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
    CONSTRAINT fk_inventory_items_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS inventory_movements (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id INT UNSIGNED NOT NULL,
    product_id INT UNSIGNED NOT NULL,
    branch_id INT UNSIGNED NOT NULL DEFAULT 0,
    item_id BIGINT UNSIGNED NOT NULL,
    movement_type ENUM('purchase','sale','consumption','return','adjustment') NOT NULL,
    quantity_delta DECIMAL(14,3) NOT NULL,
    unit_cost DECIMAL(14,2) NOT NULL DEFAULT 0,
    reference_type VARCHAR(40) NULL,
    reference_id BIGINT UNSIGNED NULL,
    note VARCHAR(255) NOT NULL DEFAULT '',
    actor_user_id INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_inventory_movements_scope_time (tenant_id, product_id, branch_id, created_at),
    KEY idx_inventory_movements_item_time (item_id, created_at),
    KEY idx_inventory_movements_reference (reference_type, reference_id),
    CONSTRAINT fk_inventory_movements_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
    CONSTRAINT fk_inventory_movements_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
    CONSTRAINT fk_inventory_movements_item FOREIGN KEY (item_id) REFERENCES inventory_items(id) ON DELETE CASCADE,
    CONSTRAINT fk_inventory_movements_actor FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hospitality_kitchen_tickets (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id INT UNSIGNED NOT NULL,
    product_id INT UNSIGNED NOT NULL,
    branch_id INT UNSIGNED NOT NULL DEFAULT 0,
    order_id BIGINT UNSIGNED NOT NULL,
    station VARCHAR(60) NOT NULL DEFAULT 'main',
    status ENUM('queued','preparing','ready','served','canceled') NOT NULL DEFAULT 'queued',
    priority TINYINT UNSIGNED NOT NULL DEFAULT 0,
    queued_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    started_at DATETIME NULL,
    ready_at DATETIME NULL,
    served_at DATETIME NULL,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_hospitality_ticket_order (tenant_id, product_id, order_id),
    KEY idx_hospitality_ticket_queue (tenant_id, product_id, branch_id, status, priority, queued_at),
    CONSTRAINT fk_hospitality_ticket_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
    CONSTRAINT fk_hospitality_ticket_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
    CONSTRAINT fk_hospitality_ticket_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
    CONSTRAINT fk_hospitality_ticket_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hospitality_kitchen_ticket_events (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    ticket_id BIGINT UNSIGNED NOT NULL,
    from_status VARCHAR(20) NULL,
    to_status VARCHAR(20) NOT NULL,
    note VARCHAR(255) NOT NULL DEFAULT '',
    actor_user_id INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_kitchen_ticket_events_ticket (ticket_id, created_at),
    CONSTRAINT fk_kitchen_ticket_events_ticket FOREIGN KEY (ticket_id) REFERENCES hospitality_kitchen_tickets(id) ON DELETE CASCADE,
    CONSTRAINT fk_kitchen_ticket_events_actor FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS salon_services (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id INT UNSIGNED NOT NULL,
    product_id INT UNSIGNED NOT NULL,
    branch_id INT UNSIGNED NOT NULL DEFAULT 0,
    code VARCHAR(60) NOT NULL,
    name VARCHAR(160) NOT NULL,
    duration_minutes SMALLINT UNSIGNED NOT NULL,
    price BIGINT UNSIGNED NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_salon_service_code (tenant_id, product_id, branch_id, code),
    KEY idx_salon_services_scope (tenant_id, product_id, branch_id, is_active),
    CONSTRAINT fk_salon_services_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
    CONSTRAINT fk_salon_services_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
    CONSTRAINT fk_salon_services_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS salon_staff (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id INT UNSIGNED NOT NULL,
    product_id INT UNSIGNED NOT NULL,
    branch_id INT UNSIGNED NOT NULL DEFAULT 0,
    user_id INT UNSIGNED NULL,
    display_name VARCHAR(120) NOT NULL,
    commission_percent DECIMAL(5,2) NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_salon_staff_scope (tenant_id, product_id, branch_id, is_active),
    KEY idx_salon_staff_user (tenant_id, user_id),
    CONSTRAINT fk_salon_staff_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
    CONSTRAINT fk_salon_staff_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
    CONSTRAINT fk_salon_staff_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS salon_appointments (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id INT UNSIGNED NOT NULL,
    product_id INT UNSIGNED NOT NULL,
    branch_id INT UNSIGNED NOT NULL DEFAULT 0,
    service_id BIGINT UNSIGNED NOT NULL,
    staff_id BIGINT UNSIGNED NOT NULL,
    customer_name VARCHAR(120) NOT NULL,
    customer_phone VARCHAR(20) NOT NULL DEFAULT '',
    starts_at DATETIME NOT NULL,
    ends_at DATETIME NOT NULL,
    status ENUM('pending','confirmed','completed','canceled','no_show') NOT NULL DEFAULT 'confirmed',
    price_snapshot BIGINT UNSIGNED NOT NULL DEFAULT 0,
    commission_percent_snapshot DECIMAL(5,2) NOT NULL DEFAULT 0,
    note VARCHAR(500) NOT NULL DEFAULT '',
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_salon_appointments_calendar (tenant_id, product_id, branch_id, starts_at, ends_at),
    KEY idx_salon_appointments_staff (tenant_id, product_id, staff_id, starts_at, ends_at, status),
    CONSTRAINT fk_salon_appointments_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
    CONSTRAINT fk_salon_appointments_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
    CONSTRAINT fk_salon_appointments_service FOREIGN KEY (service_id) REFERENCES salon_services(id) ON DELETE RESTRICT,
    CONSTRAINT fk_salon_appointments_staff FOREIGN KEY (staff_id) REFERENCES salon_staff(id) ON DELETE RESTRICT,
    CONSTRAINT fk_salon_appointments_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS salon_commissions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id INT UNSIGNED NOT NULL,
    product_id INT UNSIGNED NOT NULL,
    branch_id INT UNSIGNED NOT NULL DEFAULT 0,
    appointment_id BIGINT UNSIGNED NOT NULL,
    staff_id BIGINT UNSIGNED NOT NULL,
    gross_amount BIGINT UNSIGNED NOT NULL,
    commission_percent DECIMAL(5,2) NOT NULL,
    commission_amount BIGINT UNSIGNED NOT NULL,
    status ENUM('pending','approved','paid','void') NOT NULL DEFAULT 'pending',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_salon_commission_appointment (appointment_id),
    KEY idx_salon_commissions_scope (tenant_id, product_id, branch_id, staff_id, status, created_at),
    CONSTRAINT fk_salon_commissions_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
    CONSTRAINT fk_salon_commissions_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
    CONSTRAINT fk_salon_commissions_appointment FOREIGN KEY (appointment_id) REFERENCES salon_appointments(id) ON DELETE CASCADE,
    CONSTRAINT fk_salon_commissions_staff FOREIGN KEY (staff_id) REFERENCES salon_staff(id) ON DELETE RESTRICT
 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @menuchi_ddl = IF(
    (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='salon_commissions' AND column_name='branch_id')=0,
    'ALTER TABLE salon_commissions ADD COLUMN branch_id INT UNSIGNED NOT NULL DEFAULT 0 AFTER product_id',
    'DO 0'
);
PREPARE menuchi_stmt FROM @menuchi_ddl;
EXECUTE menuchi_stmt;
DEALLOCATE PREPARE menuchi_stmt;

CREATE TABLE IF NOT EXISTS education_students (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id INT UNSIGNED NOT NULL,
    product_id INT UNSIGNED NOT NULL,
    branch_id INT UNSIGNED NOT NULL DEFAULT 0,
    student_code VARCHAR(60) NULL,
    full_name VARCHAR(160) NOT NULL,
    phone VARCHAR(20) NOT NULL DEFAULT '',
    email VARCHAR(190) NULL,
    status ENUM('active','inactive','archived') NOT NULL DEFAULT 'active',
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_education_student_code (tenant_id, product_id, student_code),
    KEY idx_education_students_scope (tenant_id, product_id, branch_id, status),
    KEY idx_education_students_phone (tenant_id, product_id, phone),
    CONSTRAINT fk_education_students_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
    CONSTRAINT fk_education_students_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
    CONSTRAINT fk_education_students_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS education_courses (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id INT UNSIGNED NOT NULL,
    product_id INT UNSIGNED NOT NULL,
    code VARCHAR(60) NOT NULL,
    title VARCHAR(160) NOT NULL,
    description VARCHAR(1000) NOT NULL DEFAULT '',
    duration_weeks SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    price BIGINT UNSIGNED NOT NULL DEFAULT 0,
    status ENUM('draft','published','archived') NOT NULL DEFAULT 'draft',
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_education_course_code (tenant_id, product_id, code),
    KEY idx_education_courses_scope (tenant_id, product_id, status),
    CONSTRAINT fk_education_courses_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
    CONSTRAINT fk_education_courses_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
    CONSTRAINT fk_education_courses_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS education_classes (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id INT UNSIGNED NOT NULL,
    product_id INT UNSIGNED NOT NULL,
    branch_id INT UNSIGNED NOT NULL DEFAULT 0,
    course_id BIGINT UNSIGNED NOT NULL,
    title VARCHAR(160) NOT NULL,
    instructor_name VARCHAR(120) NOT NULL DEFAULT '',
    starts_at DATETIME NOT NULL,
    ends_at DATETIME NOT NULL,
    capacity SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    status ENUM('planned','open','in_progress','completed','canceled') NOT NULL DEFAULT 'planned',
    created_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_education_classes_scope (tenant_id, product_id, branch_id, starts_at, status),
    CONSTRAINT fk_education_classes_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
    CONSTRAINT fk_education_classes_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
    CONSTRAINT fk_education_classes_course FOREIGN KEY (course_id) REFERENCES education_courses(id) ON DELETE RESTRICT,
    CONSTRAINT fk_education_classes_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS education_enrollments (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id INT UNSIGNED NOT NULL,
    product_id INT UNSIGNED NOT NULL,
    class_id BIGINT UNSIGNED NOT NULL,
    student_id BIGINT UNSIGNED NOT NULL,
    status ENUM('active','completed','canceled') NOT NULL DEFAULT 'active',
    enrolled_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_education_enrollment (class_id, student_id),
    KEY idx_education_enrollments_scope (tenant_id, product_id, class_id, status),
    CONSTRAINT fk_education_enrollments_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
    CONSTRAINT fk_education_enrollments_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
    CONSTRAINT fk_education_enrollments_class FOREIGN KEY (class_id) REFERENCES education_classes(id) ON DELETE CASCADE,
    CONSTRAINT fk_education_enrollments_student FOREIGN KEY (student_id) REFERENCES education_students(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS education_attendance (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id INT UNSIGNED NOT NULL,
    product_id INT UNSIGNED NOT NULL,
    class_id BIGINT UNSIGNED NOT NULL,
    student_id BIGINT UNSIGNED NOT NULL,
    session_date DATE NOT NULL,
    status ENUM('present','absent','late','excused') NOT NULL,
    note VARCHAR(255) NOT NULL DEFAULT '',
    recorded_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_education_attendance_session (class_id, student_id, session_date),
    KEY idx_education_attendance_scope (tenant_id, product_id, class_id, session_date),
    CONSTRAINT fk_education_attendance_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
    CONSTRAINT fk_education_attendance_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
    CONSTRAINT fk_education_attendance_class FOREIGN KEY (class_id) REFERENCES education_classes(id) ON DELETE CASCADE,
    CONSTRAINT fk_education_attendance_student FOREIGN KEY (student_id) REFERENCES education_students(id) ON DELETE CASCADE,
    CONSTRAINT fk_education_attendance_recorder FOREIGN KEY (recorded_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Register the first executable vertical slices. Products remain in development
-- until product acceptance and the Dashboard Engine are complete.
INSERT IGNORE INTO features(feature_key,name,value_type) VALUES
('inventory.enabled','Inventory ledger','boolean'),
('restaurant.operations.enabled','Restaurant operations','boolean'),
('cafe.operations.enabled','Cafe operations','boolean'),
('salon.operations.enabled','Salon operations','boolean'),
('education.operations.enabled','Education operations','boolean');

INSERT IGNORE INTO modules(slug,name,version,status,manifest_json) VALUES
('inventory-ledger','دفتر موجودی مشترک','1.0.0','development','{"schema_version":1,"type":"shared","core_constraint":"*","industries":["restaurant","cafe","apparel","pet-shop","bakery","florist","auto-repair","hotel"],"permissions":["inventory.view","inventory.manage"],"entitlements":["inventory.enabled"],"dependencies":[],"capabilities":[],"data":{"tables":["inventory_items","inventory_movements"],"tenant_scoped":true,"branch_scoped":true,"sensitive":false}}'),
('restaurant-operations','عملیات رستوران','1.0.0','development','{"schema_version":1,"type":"industry","core_constraint":"*","industries":["restaurant"],"permissions":["tables.view","tables.manage","hospitality.kitchen.view","hospitality.kitchen.manage"],"entitlements":["restaurant.operations.enabled"],"dependencies":[],"capabilities":[{"industry":"restaurant","key":"restaurant.orders","mode":"provides"},{"industry":"restaurant","key":"restaurant.tables","mode":"provides"},{"industry":"restaurant","key":"restaurant.kitchen","mode":"provides"}],"data":{"tables":["dining_tables","hospitality_kitchen_tickets","hospitality_kitchen_ticket_events"],"tenant_scoped":true,"branch_scoped":true,"sensitive":false}}'),
('cafe-operations','عملیات کافه','1.0.0','development','{"schema_version":1,"type":"industry","core_constraint":"*","industries":["cafe"],"permissions":["cafe.orders.view","cafe.orders.manage"],"entitlements":["cafe.operations.enabled"],"dependencies":[{"module":"inventory-ledger","constraint":"^1.0.0","type":"required"}],"capabilities":[{"industry":"cafe","key":"cafe.orders","mode":"provides"},{"industry":"cafe","key":"cafe.menu","mode":"provides"}],"data":{"tables":[],"tenant_scoped":true,"branch_scoped":true,"sensitive":false}}'),
('salon-operations','عملیات سالن زیبایی','1.0.0','development','{"schema_version":1,"type":"industry","core_constraint":"*","industries":["salon"],"permissions":["salon.services.view","salon.services.manage","salon.staff.view","salon.staff.manage","salon.appointments.view","salon.appointments.manage","salon.commissions.view"],"entitlements":["salon.operations.enabled"],"dependencies":[],"capabilities":[{"industry":"salon","key":"salon.appointments","mode":"provides"},{"industry":"salon","key":"salon.staff","mode":"provides"},{"industry":"salon","key":"salon.commissions","mode":"provides"}],"data":{"tables":["salon_services","salon_staff","salon_appointments","salon_commissions"],"tenant_scoped":true,"branch_scoped":true,"sensitive":false}}'),
('education-operations','عملیات آموزشگاه','1.0.0','development','{"schema_version":1,"type":"industry","core_constraint":"*","industries":["education"],"permissions":["education.students.view","education.students.manage","education.courses.view","education.courses.manage","education.classes.view","education.classes.manage","education.attendance.view","education.attendance.manage"],"entitlements":["education.operations.enabled"],"dependencies":[],"capabilities":[{"industry":"education","key":"education.students","mode":"provides"},{"industry":"education","key":"education.courses","mode":"provides"},{"industry":"education","key":"education.attendance","mode":"provides"}],"data":{"tables":["education_students","education_courses","education_classes","education_enrollments","education_attendance"],"tenant_scoped":true,"branch_scoped":true,"sensitive":false}}');

INSERT IGNORE INTO module_versions(module_id,version,core_constraint,manifest_json,manifest_checksum,status)
SELECT id,version,'*',manifest_json,SHA2(CAST(manifest_json AS CHAR),256),status
FROM modules WHERE slug IN ('inventory-ledger','restaurant-operations','cafe-operations','salon-operations','education-operations');

INSERT IGNORE INTO permissions(slug,name)
SELECT p.slug,p.slug FROM (
    SELECT 'inventory.view' slug UNION ALL SELECT 'inventory.manage'
    UNION ALL SELECT 'hospitality.kitchen.view' UNION ALL SELECT 'hospitality.kitchen.manage'
    UNION ALL SELECT 'tables.view' UNION ALL SELECT 'tables.manage'
    UNION ALL SELECT 'cafe.orders.view' UNION ALL SELECT 'cafe.orders.manage'
    UNION ALL SELECT 'salon.services.view' UNION ALL SELECT 'salon.services.manage'
    UNION ALL SELECT 'salon.staff.view' UNION ALL SELECT 'salon.staff.manage'
    UNION ALL SELECT 'salon.appointments.view' UNION ALL SELECT 'salon.appointments.manage'
    UNION ALL SELECT 'salon.commissions.view'
    UNION ALL SELECT 'education.students.view' UNION ALL SELECT 'education.students.manage'
    UNION ALL SELECT 'education.courses.view' UNION ALL SELECT 'education.courses.manage'
    UNION ALL SELECT 'education.classes.view' UNION ALL SELECT 'education.classes.manage'
    UNION ALL SELECT 'education.attendance.view' UNION ALL SELECT 'education.attendance.manage'
) p;

INSERT IGNORE INTO module_permissions(module_id,permission_id)
SELECT m.id,p.id FROM modules m JOIN permissions p ON
    (m.slug='inventory-ledger' AND p.slug IN ('inventory.view','inventory.manage')) OR
    (m.slug='restaurant-operations' AND p.slug IN ('tables.view','tables.manage','hospitality.kitchen.view','hospitality.kitchen.manage')) OR
    (m.slug='cafe-operations' AND p.slug IN ('cafe.orders.view','cafe.orders.manage')) OR
    (m.slug='salon-operations' AND p.slug LIKE 'salon.%') OR
    (m.slug='education-operations' AND p.slug LIKE 'education.%')
WHERE m.slug IN ('inventory-ledger','restaurant-operations','cafe-operations','salon-operations','education-operations');

-- Owners receive all declared module permissions; managers receive operational access.
INSERT IGNORE INTO role_permissions(role_id,permission_id)
SELECT r.id,p.id FROM roles r JOIN permissions p
WHERE r.tenant_id IS NULL AND r.slug='owner'
  AND p.slug IN (
    'inventory.view','inventory.manage','tables.view','tables.manage','hospitality.kitchen.view','hospitality.kitchen.manage',
    'cafe.orders.view','cafe.orders.manage','salon.services.view','salon.services.manage',
    'salon.staff.view','salon.staff.manage','salon.appointments.view','salon.appointments.manage',
    'salon.commissions.view','education.students.view','education.students.manage',
    'education.courses.view','education.courses.manage','education.classes.view','education.classes.manage',
    'education.attendance.view','education.attendance.manage'
  );
INSERT IGNORE INTO role_permissions(role_id,permission_id)
SELECT r.id,p.id FROM roles r JOIN permissions p
WHERE r.tenant_id IS NULL AND r.slug='manager'
  AND p.slug IN (
    'inventory.view','inventory.manage','tables.view','tables.manage','hospitality.kitchen.view','hospitality.kitchen.manage',
    'cafe.orders.view','cafe.orders.manage','salon.services.view','salon.services.manage',
    'salon.staff.view','salon.staff.manage','salon.appointments.view','salon.appointments.manage',
    'salon.commissions.view','education.students.view','education.students.manage',
    'education.courses.view','education.courses.manage','education.classes.view','education.classes.manage',
    'education.attendance.view','education.attendance.manage'
  );
INSERT IGNORE INTO role_permissions(role_id,permission_id)
SELECT r.id,p.id FROM roles r JOIN permissions p
WHERE r.tenant_id IS NULL AND r.slug='staff'
  AND p.slug IN ('inventory.view','tables.view','hospitality.kitchen.view','cafe.orders.view','salon.services.view',
    'salon.staff.view','salon.appointments.view','salon.commissions.view','education.students.view',
    'education.courses.view','education.classes.view','education.attendance.view');

INSERT IGNORE INTO module_entitlements(module_id,feature_key,is_required)
SELECT m.id,f.feature_key,1 FROM modules m JOIN features f ON
    (m.slug='inventory-ledger' AND f.feature_key='inventory.enabled') OR
    (m.slug='restaurant-operations' AND f.feature_key='restaurant.operations.enabled') OR
    (m.slug='cafe-operations' AND f.feature_key='cafe.operations.enabled') OR
    (m.slug='salon-operations' AND f.feature_key='salon.operations.enabled') OR
    (m.slug='education-operations' AND f.feature_key='education.operations.enabled')
WHERE m.slug IN ('inventory-ledger','restaurant-operations','cafe-operations','salon-operations','education-operations');

INSERT IGNORE INTO module_capabilities(module_id,capability_id,capability_mode)
SELECT m.id,c.id,mc.mode FROM modules m
JOIN (
    SELECT 'restaurant-operations' module_slug,'restaurant' industry_slug,'restaurant.orders' capability_key,'provides' mode
    UNION ALL SELECT 'restaurant-operations','restaurant','restaurant.tables','provides'
    UNION ALL SELECT 'restaurant-operations','restaurant','restaurant.kitchen','provides'
    UNION ALL SELECT 'cafe-operations','cafe','cafe.orders','provides'
    UNION ALL SELECT 'cafe-operations','cafe','cafe.menu','provides'
    UNION ALL SELECT 'salon-operations','salon','salon.appointments','provides'
    UNION ALL SELECT 'salon-operations','salon','salon.staff','provides'
    UNION ALL SELECT 'salon-operations','salon','salon.commissions','provides'
    UNION ALL SELECT 'education-operations','education','education.students','provides'
    UNION ALL SELECT 'education-operations','education','education.courses','provides'
    UNION ALL SELECT 'education-operations','education','education.attendance','provides'
) mc ON mc.module_slug=m.slug
JOIN industries i ON i.slug=mc.industry_slug
JOIN industry_capabilities c ON c.industry_id=i.id AND c.capability_key=mc.capability_key;

INSERT IGNORE INTO industry_modules(industry_id,module_id,requirement,enabled_by_default,sort_order)
SELECT i.id,m.id,'recommended',0,50 FROM industries i JOIN modules m ON
    (i.slug='restaurant' AND m.slug IN ('restaurant-operations','inventory-ledger')) OR
    (i.slug='cafe' AND m.slug IN ('cafe-operations','inventory-ledger')) OR
    (i.slug='salon' AND m.slug='salon-operations') OR
    (i.slug='education' AND m.slug='education-operations');

INSERT IGNORE INTO product_modules(product_id,module_id,is_required,version_constraint,is_enabled,config_json)
SELECT p.id,m.id,
    CASE WHEN m.slug IN ('restaurant-operations','cafe-operations','salon-operations','education-operations') THEN 1 ELSE 0 END,
    '^1.0.0',1,NULL
FROM saas_products p JOIN modules m ON
    (p.slug='restaurant-management' AND m.slug IN ('restaurant-operations','inventory-ledger')) OR
    (p.slug='cafe-management' AND m.slug IN ('cafe-operations','inventory-ledger')) OR
    (p.slug='salon-management' AND m.slug='salon-operations') OR
    (p.slug='education-management' AND m.slug='education-operations');

-- Capabilities become available only when their corresponding service/API slice exists.
UPDATE industry_capabilities SET delivery_status='available'
WHERE (capability_key IN ('restaurant.orders','restaurant.tables','restaurant.kitchen') AND industry_id=(SELECT id FROM industries WHERE slug='restaurant'))
   OR (capability_key IN ('cafe.orders','cafe.menu') AND industry_id=(SELECT id FROM industries WHERE slug='cafe'))
   OR (capability_key IN ('salon.appointments','salon.staff','salon.commissions') AND industry_id=(SELECT id FROM industries WHERE slug='salon'))
   OR (capability_key IN ('education.students','education.courses','education.attendance') AND industry_id=(SELECT id FROM industries WHERE slug='education'));
