-- Phase 4.4 catalog contracts for bookable services, packages and hotel room profiles.
CREATE TABLE IF NOT EXISTS clinic_services (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 tenant_id INT UNSIGNED NOT NULL,
 product_id INT UNSIGNED NOT NULL,
 branch_id INT UNSIGNED NOT NULL DEFAULT 0,
 code VARCHAR(60) NOT NULL,
 name VARCHAR(160) NOT NULL,
 duration_minutes SMALLINT UNSIGNED NOT NULL,
 required_skill_key VARCHAR(80) NOT NULL DEFAULT '',
 status ENUM('active','archived') NOT NULL DEFAULT 'active',
 created_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_clinic_service_code(tenant_id,product_id,branch_id,code),
 KEY idx_clinic_service_scope(tenant_id,product_id,branch_id,status),
 CONSTRAINT fk_clinic_service_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
 CONSTRAINT fk_clinic_service_product FOREIGN KEY(product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
 CONSTRAINT fk_clinic_service_creator FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE SET NULL,
 CONSTRAINT chk_clinic_service_duration CHECK(duration_minutes BETWEEN 5 AND 480)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS veterinary_services (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 tenant_id INT UNSIGNED NOT NULL,
 product_id INT UNSIGNED NOT NULL,
 branch_id INT UNSIGNED NOT NULL DEFAULT 0,
 code VARCHAR(60) NOT NULL,
 name VARCHAR(160) NOT NULL,
 duration_minutes SMALLINT UNSIGNED NOT NULL,
 required_skill_key VARCHAR(80) NOT NULL DEFAULT '',
 status ENUM('active','archived') NOT NULL DEFAULT 'active',
 created_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_veterinary_service_code(tenant_id,product_id,branch_id,code),
 KEY idx_veterinary_service_scope(tenant_id,product_id,branch_id,status),
 CONSTRAINT fk_veterinary_service_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
 CONSTRAINT fk_veterinary_service_product FOREIGN KEY(product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
 CONSTRAINT fk_veterinary_service_creator FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE SET NULL,
 CONSTRAINT chk_veterinary_service_duration CHECK(duration_minutes BETWEEN 5 AND 480)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS event_venue_packages (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 tenant_id INT UNSIGNED NOT NULL,
 product_id INT UNSIGNED NOT NULL,
 branch_id INT UNSIGNED NOT NULL DEFAULT 0,
 code VARCHAR(60) NOT NULL,
 name VARCHAR(160) NOT NULL,
 description VARCHAR(1000) NOT NULL DEFAULT '',
 required_resource_types_json TEXT NOT NULL,
 status ENUM('active','archived') NOT NULL DEFAULT 'active',
 created_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_event_package_code(tenant_id,product_id,branch_id,code),
 KEY idx_event_package_scope(tenant_id,product_id,branch_id,status),
 CONSTRAINT fk_event_package_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
 CONSTRAINT fk_event_package_product FOREIGN KEY(product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
 CONSTRAINT fk_event_package_creator FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS photography_packages (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 tenant_id INT UNSIGNED NOT NULL,
 product_id INT UNSIGNED NOT NULL,
 branch_id INT UNSIGNED NOT NULL DEFAULT 0,
 code VARCHAR(60) NOT NULL,
 name VARCHAR(160) NOT NULL,
 description VARCHAR(1000) NOT NULL DEFAULT '',
 session_duration_minutes SMALLINT UNSIGNED NOT NULL,
 required_resource_types_json TEXT NOT NULL,
 status ENUM('active','archived') NOT NULL DEFAULT 'active',
 created_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_photography_package_code(tenant_id,product_id,branch_id,code),
 KEY idx_photography_package_scope(tenant_id,product_id,branch_id,status),
 CONSTRAINT fk_photography_package_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
 CONSTRAINT fk_photography_package_product FOREIGN KEY(product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
 CONSTRAINT fk_photography_package_creator FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE SET NULL,
 CONSTRAINT chk_photography_package_duration CHECK(session_duration_minutes BETWEEN 5 AND 720)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hotel_room_profiles (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 tenant_id INT UNSIGNED NOT NULL,
 product_id INT UNSIGNED NOT NULL,
 branch_id INT UNSIGNED NOT NULL DEFAULT 0,
 resource_id BIGINT UNSIGNED NOT NULL,
 room_type VARCHAR(80) NOT NULL,
 bed_configuration VARCHAR(120) NOT NULL DEFAULT '',
 floor_label VARCHAR(40) NOT NULL DEFAULT '',
 amenities_json TEXT NOT NULL,
 status ENUM('active','archived') NOT NULL DEFAULT 'active',
 created_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_hotel_room_profile_resource(resource_id),
 KEY idx_hotel_room_profile_scope(tenant_id,product_id,branch_id,status),
 CONSTRAINT fk_hotel_room_profile_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
 CONSTRAINT fk_hotel_room_profile_product FOREIGN KEY(product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
 CONSTRAINT fk_hotel_room_profile_resource FOREIGN KEY(resource_id) REFERENCES resources(id) ON DELETE RESTRICT,
 CONSTRAINT fk_hotel_room_profile_creator FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='clinic_appointments' AND column_name='service_id')=0,'ALTER TABLE clinic_appointments ADD COLUMN service_id BIGINT UNSIGNED NULL AFTER code','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;
SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='veterinary_appointments' AND column_name='service_id')=0,'ALTER TABLE veterinary_appointments ADD COLUMN service_id BIGINT UNSIGNED NULL AFTER code','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;
SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='event_bookings' AND column_name='package_id')=0,'ALTER TABLE event_bookings ADD COLUMN package_id BIGINT UNSIGNED NULL AFTER code','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;
SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='photography_projects' AND column_name='package_id')=0,'ALTER TABLE photography_projects ADD COLUMN package_id BIGINT UNSIGNED NULL AFTER code','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;

SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='clinic_appointments' AND index_name='idx_clinic_appointment_service')=0,'CREATE INDEX idx_clinic_appointment_service ON clinic_appointments(service_id)','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;
SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='veterinary_appointments' AND index_name='idx_veterinary_appointment_service')=0,'CREATE INDEX idx_veterinary_appointment_service ON veterinary_appointments(service_id)','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;
SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='event_bookings' AND index_name='idx_event_booking_package')=0,'CREATE INDEX idx_event_booking_package ON event_bookings(package_id)','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;
SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='photography_projects' AND index_name='idx_photography_project_package')=0,'CREATE INDEX idx_photography_project_package ON photography_projects(package_id)','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;

SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND table_name='clinic_appointments' AND constraint_name='fk_clinic_appointment_service')=0,'ALTER TABLE clinic_appointments ADD CONSTRAINT fk_clinic_appointment_service FOREIGN KEY(service_id) REFERENCES clinic_services(id) ON DELETE RESTRICT','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;
SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND table_name='veterinary_appointments' AND constraint_name='fk_veterinary_appointment_service')=0,'ALTER TABLE veterinary_appointments ADD CONSTRAINT fk_veterinary_appointment_service FOREIGN KEY(service_id) REFERENCES veterinary_services(id) ON DELETE RESTRICT','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;
SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND table_name='event_bookings' AND constraint_name='fk_event_booking_package')=0,'ALTER TABLE event_bookings ADD CONSTRAINT fk_event_booking_package FOREIGN KEY(package_id) REFERENCES event_venue_packages(id) ON DELETE RESTRICT','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;
SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND table_name='photography_projects' AND constraint_name='fk_photography_project_package')=0,'ALTER TABLE photography_projects ADD CONSTRAINT fk_photography_project_package FOREIGN KEY(package_id) REFERENCES photography_packages(id) ON DELETE RESTRICT','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;
