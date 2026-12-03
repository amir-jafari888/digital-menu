-- Phase 4.4: explicit travel departures, hotel housekeeping and booking metadata.
-- Legacy travel rows remain unassigned; no trip/departure identity is inferred.
CREATE TABLE IF NOT EXISTS travel_trips (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 tenant_id INT UNSIGNED NOT NULL,
 product_id INT UNSIGNED NOT NULL,
 branch_id INT UNSIGNED NOT NULL DEFAULT 0,
 code VARCHAR(60) NOT NULL,
 title VARCHAR(160) NOT NULL,
 description VARCHAR(1000) NOT NULL DEFAULT '',
 status ENUM('draft','active','archived') NOT NULL DEFAULT 'draft',
 created_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_travel_trip_code(tenant_id,product_id,branch_id,code),
 KEY idx_travel_trip_scope(tenant_id,product_id,branch_id,status),
 CONSTRAINT fk_travel_trip_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
 CONSTRAINT fk_travel_trip_product FOREIGN KEY(product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
 CONSTRAINT fk_travel_trip_creator FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS travel_departures (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 tenant_id INT UNSIGNED NOT NULL,
 product_id INT UNSIGNED NOT NULL,
 branch_id INT UNSIGNED NOT NULL DEFAULT 0,
 trip_id BIGINT UNSIGNED NOT NULL,
 resource_id BIGINT UNSIGNED NOT NULL,
 code VARCHAR(60) NOT NULL,
 departure_at DATETIME NOT NULL,
 arrival_at DATETIME NOT NULL,
 capacity SMALLINT UNSIGNED NOT NULL,
 status ENUM('scheduled','closed','departed','completed','canceled') NOT NULL DEFAULT 'scheduled',
 created_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_travel_departure_code(tenant_id,product_id,branch_id,code),
 UNIQUE KEY uq_travel_departure_resource(resource_id),
 KEY idx_travel_departure_trip_time(tenant_id,product_id,branch_id,trip_id,departure_at),
 CONSTRAINT fk_travel_departure_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
 CONSTRAINT fk_travel_departure_product FOREIGN KEY(product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
 CONSTRAINT fk_travel_departure_trip FOREIGN KEY(trip_id) REFERENCES travel_trips(id) ON DELETE RESTRICT,
 CONSTRAINT fk_travel_departure_resource FOREIGN KEY(resource_id) REFERENCES resources(id) ON DELETE RESTRICT,
 CONSTRAINT fk_travel_departure_creator FOREIGN KEY(created_by) REFERENCES users(id) ON DELETE SET NULL,
 CONSTRAINT chk_travel_departure_range CHECK(arrival_at>departure_at AND capacity>0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='travel_bookings' AND column_name='departure_id')=0,'ALTER TABLE travel_bookings ADD COLUMN departure_id BIGINT UNSIGNED NULL AFTER branch_id','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;
SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='travel_bookings' AND column_name='booking_id')=0,'ALTER TABLE travel_bookings ADD COLUMN booking_id BIGINT UNSIGNED NULL AFTER departure_id','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;
SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='travel_bookings' AND column_name='idempotency_key')=0,'ALTER TABLE travel_bookings ADD COLUMN idempotency_key VARCHAR(100) NULL AFTER booking_id','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;
SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='travel_bookings' AND column_name='request_hash')=0,'ALTER TABLE travel_bookings ADD COLUMN request_hash CHAR(64) NULL AFTER idempotency_key','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;
SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='travel_bookings' AND index_name='uq_travel_booking_idempotency')=0,'CREATE UNIQUE INDEX uq_travel_booking_idempotency ON travel_bookings(tenant_id,product_id,branch_id,idempotency_key)','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;
SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND table_name='travel_bookings' AND constraint_name='fk_travel_booking_departure')=0,'ALTER TABLE travel_bookings ADD CONSTRAINT fk_travel_booking_departure FOREIGN KEY(departure_id) REFERENCES travel_departures(id) ON DELETE RESTRICT','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;
SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND table_name='travel_bookings' AND constraint_name='fk_travel_booking_booking')=0,'ALTER TABLE travel_bookings ADD CONSTRAINT fk_travel_booking_booking FOREIGN KEY(booking_id) REFERENCES bookings(id) ON DELETE RESTRICT','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;

SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='event_bookings' AND column_name='ends_at')=0,'ALTER TABLE event_bookings ADD COLUMN ends_at DATETIME NULL AFTER event_at','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;
SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='photography_projects' AND column_name='session_duration_minutes')=0,'ALTER TABLE photography_projects ADD COLUMN session_duration_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 60 AFTER session_at','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;

CREATE TABLE IF NOT EXISTS hotel_room_housekeeping (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 tenant_id INT UNSIGNED NOT NULL,
 product_id INT UNSIGNED NOT NULL,
 branch_id INT UNSIGNED NOT NULL DEFAULT 0,
 resource_id BIGINT UNSIGNED NOT NULL,
 status ENUM('clean','dirty','cleaning','inspected','out_of_service') NOT NULL DEFAULT 'clean',
 note VARCHAR(255) NOT NULL DEFAULT '',
 updated_by INT UNSIGNED NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 PRIMARY KEY(id),
 UNIQUE KEY uq_hotel_housekeeping_resource(resource_id),
 KEY idx_hotel_housekeeping_scope(tenant_id,product_id,branch_id,status),
 CONSTRAINT fk_hotel_housekeeping_tenant FOREIGN KEY(tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
 CONSTRAINT fk_hotel_housekeeping_product FOREIGN KEY(product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
 CONSTRAINT fk_hotel_housekeeping_resource FOREIGN KEY(resource_id) REFERENCES resources(id) ON DELETE CASCADE,
 CONSTRAINT fk_hotel_housekeeping_actor FOREIGN KEY(updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='education_classes' AND column_name='classroom_resource_id')=0,'ALTER TABLE education_classes ADD COLUMN classroom_resource_id BIGINT UNSIGNED NULL AFTER capacity','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;
SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='education_classes' AND column_name='instructor_resource_id')=0,'ALTER TABLE education_classes ADD COLUMN instructor_resource_id BIGINT UNSIGNED NULL AFTER classroom_resource_id','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;
SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='education_classes' AND column_name='booking_id')=0,'ALTER TABLE education_classes ADD COLUMN booking_id BIGINT UNSIGNED NULL AFTER instructor_resource_id','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;
SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='education_classes' AND index_name='uq_education_class_booking')=0,'CREATE UNIQUE INDEX uq_education_class_booking ON education_classes(booking_id)','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;
SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND table_name='education_classes' AND constraint_name='fk_education_classroom_resource')=0,'ALTER TABLE education_classes ADD CONSTRAINT fk_education_classroom_resource FOREIGN KEY(classroom_resource_id) REFERENCES resources(id) ON DELETE RESTRICT','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;
SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND table_name='education_classes' AND constraint_name='fk_education_instructor_resource')=0,'ALTER TABLE education_classes ADD CONSTRAINT fk_education_instructor_resource FOREIGN KEY(instructor_resource_id) REFERENCES resources(id) ON DELETE RESTRICT','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;
SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND table_name='education_classes' AND constraint_name='fk_education_class_booking')=0,'ALTER TABLE education_classes ADD CONSTRAINT fk_education_class_booking FOREIGN KEY(booking_id) REFERENCES bookings(id) ON DELETE RESTRICT','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;

SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='salon_staff' AND column_name='staff_profile_id')=0,'ALTER TABLE salon_staff ADD COLUMN staff_profile_id BIGINT UNSIGNED NULL AFTER resource_id','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;
SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='salon_staff' AND index_name='uq_salon_staff_profile')=0,'CREATE UNIQUE INDEX uq_salon_staff_profile ON salon_staff(staff_profile_id)','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;
SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND table_name='salon_staff' AND constraint_name='fk_salon_staff_profile')=0,'ALTER TABLE salon_staff ADD CONSTRAINT fk_salon_staff_profile FOREIGN KEY(staff_profile_id) REFERENCES staff_profiles(id) ON DELETE RESTRICT','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;
