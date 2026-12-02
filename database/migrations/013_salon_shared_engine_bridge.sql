-- Phase 4.2: bridge legacy salon appointments and staff to shared Resource/Booking and CRM.
SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='salon_staff' AND column_name='resource_id')=0,'ALTER TABLE salon_staff ADD COLUMN resource_id BIGINT UNSIGNED NULL AFTER user_id','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;

SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='salon_appointments' AND column_name='booking_id')=0,'ALTER TABLE salon_appointments ADD COLUMN booking_id BIGINT UNSIGNED NULL AFTER staff_id','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;
SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='salon_appointments' AND column_name='customer_profile_id')=0,'ALTER TABLE salon_appointments ADD COLUMN customer_profile_id BIGINT UNSIGNED NULL AFTER booking_id','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;
SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='salon_appointments' AND column_name='idempotency_key')=0,'ALTER TABLE salon_appointments ADD COLUMN idempotency_key VARCHAR(100) NULL AFTER customer_profile_id','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;

INSERT INTO resources(tenant_id,product_id,branch_id,resource_type,code,name,capacity_units,availability_mode,status)
SELECT s.tenant_id,s.product_id,s.branch_id,'staff',CONCAT('SALON-STAFF-',s.id),s.display_name,1,'always',IF(s.is_active=1,'active','inactive')
FROM salon_staff s
LEFT JOIN resources r ON r.tenant_id=s.tenant_id AND r.product_id=s.product_id AND r.branch_id=s.branch_id AND r.code=CONCAT('SALON-STAFF-',s.id)
WHERE r.id IS NULL;
UPDATE salon_staff s
JOIN resources r ON r.tenant_id=s.tenant_id AND r.product_id=s.product_id AND r.branch_id=s.branch_id AND r.code=CONCAT('SALON-STAFF-',s.id)
SET s.resource_id=r.id
WHERE s.resource_id IS NULL;

INSERT INTO bookings(tenant_id,product_id,branch_id,code,title,starts_at,ends_at,status,idempotency_key,note,created_by)
SELECT a.tenant_id,a.product_id,a.branch_id,CONCAT('SALON-APPT-',a.id),CONCAT('Salon appointment #',a.id),a.starts_at,a.ends_at,a.status,CONCAT('salon-appointment:',a.id),a.note,a.created_by
FROM salon_appointments a
LEFT JOIN bookings b ON b.tenant_id=a.tenant_id AND b.product_id=a.product_id AND b.idempotency_key=CONCAT('salon-appointment:',a.id)
WHERE b.id IS NULL;
INSERT INTO booking_resources(tenant_id,product_id,branch_id,booking_id,resource_id,capacity_units)
SELECT a.tenant_id,a.product_id,a.branch_id,b.id,s.resource_id,1
FROM salon_appointments a
JOIN salon_staff s ON s.id=a.staff_id AND s.tenant_id=a.tenant_id AND s.product_id=a.product_id
JOIN bookings b ON b.tenant_id=a.tenant_id AND b.product_id=a.product_id AND b.idempotency_key=CONCAT('salon-appointment:',a.id)
LEFT JOIN booking_resources br ON br.booking_id=b.id AND br.resource_id=s.resource_id
WHERE s.resource_id IS NOT NULL AND br.id IS NULL;
UPDATE salon_appointments a
JOIN bookings b ON b.tenant_id=a.tenant_id AND b.product_id=a.product_id AND b.idempotency_key=CONCAT('salon-appointment:',a.id)
SET a.booking_id=b.id
WHERE a.booking_id IS NULL;
UPDATE salon_appointments SET idempotency_key=CONCAT('salon-appointment:',id) WHERE idempotency_key IS NULL;

SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='salon_appointments' AND index_name='uq_salon_appointment_booking')=0,'CREATE UNIQUE INDEX uq_salon_appointment_booking ON salon_appointments(booking_id)','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;
SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name='salon_appointments' AND index_name='uq_salon_appointment_idempotency')=0,'CREATE UNIQUE INDEX uq_salon_appointment_idempotency ON salon_appointments(tenant_id,product_id,idempotency_key)','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;

SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND table_name='salon_staff' AND constraint_name='fk_salon_staff_resource')=0,'ALTER TABLE salon_staff ADD CONSTRAINT fk_salon_staff_resource FOREIGN KEY(resource_id) REFERENCES resources(id) ON DELETE SET NULL','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;
SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND table_name='salon_appointments' AND constraint_name='fk_salon_appointment_booking')=0,'ALTER TABLE salon_appointments ADD CONSTRAINT fk_salon_appointment_booking FOREIGN KEY(booking_id) REFERENCES bookings(id) ON DELETE SET NULL','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;
SET @menuchi_ddl = IF((SELECT COUNT(*) FROM information_schema.table_constraints WHERE constraint_schema=DATABASE() AND table_name='salon_appointments' AND constraint_name='fk_salon_appointment_customer_profile')=0,'ALTER TABLE salon_appointments ADD CONSTRAINT fk_salon_appointment_customer_profile FOREIGN KEY(customer_profile_id) REFERENCES customer_profiles(id) ON DELETE SET NULL','DO 0');
PREPARE menuchi_stmt FROM @menuchi_ddl; EXECUTE menuchi_stmt; DEALLOCATE PREPARE menuchi_stmt;
