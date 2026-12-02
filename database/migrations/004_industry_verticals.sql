-- Phase 4 Slice B-F: first typed operational workflow for every remaining industry.
-- Administrative-only appointment records for clinic/veterinary; no clinical or medical data is stored.
-- Additive, idempotent and scoped by tenant/product/branch.

CREATE TABLE IF NOT EXISTS gym_memberships (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  code VARCHAR(60) NOT NULL,
  member_name VARCHAR(160) NOT NULL, phone VARCHAR(20) NOT NULL DEFAULT '', plan_name VARCHAR(120) NOT NULL, starts_at DATE NOT NULL, ends_at DATE NOT NULL, session_limit SMALLINT UNSIGNED NULL, sessions_used SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  status ENUM('active','expired','suspended','canceled') NOT NULL DEFAULT 'active',
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_gym_memberships_code (tenant_id,product_id,branch_id,code),
  KEY idx_gym_memberships_scope (tenant_id,product_id,branch_id,status,created_at),
  CONSTRAINT fk_gym_memberships_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_gym_memberships_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_gym_memberships_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS apparel_variants (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  code VARCHAR(60) NOT NULL,
  product_name VARCHAR(160) NOT NULL, sku VARCHAR(80) NOT NULL, size_label VARCHAR(40) NOT NULL DEFAULT '', color_label VARCHAR(60) NOT NULL DEFAULT '', stock_qty DECIMAL(14,3) NOT NULL DEFAULT 0, unit_price BIGINT UNSIGNED NOT NULL DEFAULT 0,
  status ENUM('active','inactive','discontinued') NOT NULL DEFAULT 'active',
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_apparel_variants_code (tenant_id,product_id,branch_id,code),
  KEY idx_apparel_variants_scope (tenant_id,product_id,branch_id,status,created_at),
  CONSTRAINT fk_apparel_variants_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_apparel_variants_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_apparel_variants_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS real_estate_listings (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  code VARCHAR(60) NOT NULL,
  title VARCHAR(180) NOT NULL, property_type VARCHAR(40) NOT NULL, city VARCHAR(100) NOT NULL, district VARCHAR(100) NOT NULL DEFAULT '', area_sqm DECIMAL(10,2) NULL, bedrooms TINYINT UNSIGNED NULL, asking_price BIGINT UNSIGNED NOT NULL DEFAULT 0,
  status ENUM('draft','active','reserved','sold','rented','archived') NOT NULL DEFAULT 'draft',
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_real_estate_listings_code (tenant_id,product_id,branch_id,code),
  KEY idx_real_estate_listings_scope (tenant_id,product_id,branch_id,status,created_at),
  CONSTRAINT fk_real_estate_listings_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_real_estate_listings_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_real_estate_listings_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS travel_bookings (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  code VARCHAR(60) NOT NULL,
  trip_name VARCHAR(160) NOT NULL, lead_name VARCHAR(160) NOT NULL, contact_phone VARCHAR(20) NOT NULL DEFAULT '', departure_at DATETIME NOT NULL, capacity SMALLINT UNSIGNED NOT NULL, passenger_count SMALLINT UNSIGNED NOT NULL DEFAULT 1, total_price BIGINT UNSIGNED NOT NULL DEFAULT 0,
  status ENUM('pending','confirmed','paid','canceled','completed') NOT NULL DEFAULT 'pending',
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_travel_bookings_code (tenant_id,product_id,branch_id,code),
  KEY idx_travel_bookings_scope (tenant_id,product_id,branch_id,status,created_at),
  CONSTRAINT fk_travel_bookings_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_travel_bookings_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_travel_bookings_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS hotel_reservations (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  code VARCHAR(60) NOT NULL,
  room_code VARCHAR(40) NOT NULL, guest_name VARCHAR(160) NOT NULL, starts_at DATETIME NOT NULL, ends_at DATETIME NOT NULL, guest_count SMALLINT UNSIGNED NOT NULL DEFAULT 1, total_price BIGINT UNSIGNED NOT NULL DEFAULT 0,
  status ENUM('pending','confirmed','checked_in','checked_out','canceled','no_show') NOT NULL DEFAULT 'pending',
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_hotel_reservations_code (tenant_id,product_id,branch_id,code),
  KEY idx_hotel_reservations_scope (tenant_id,product_id,branch_id,status,created_at),
  CONSTRAINT fk_hotel_reservations_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_hotel_reservations_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_hotel_reservations_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS auto_repair_work_orders (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  code VARCHAR(60) NOT NULL,
  vehicle_plate VARCHAR(30) NOT NULL, customer_name VARCHAR(160) NOT NULL, contact_phone VARCHAR(20) NOT NULL DEFAULT '', problem_summary VARCHAR(500) NOT NULL, estimated_cost BIGINT UNSIGNED NOT NULL DEFAULT 0, approved_cost BIGINT UNSIGNED NULL,
  status ENUM('received','inspecting','awaiting_approval','approved','in_progress','ready','delivered','canceled') NOT NULL DEFAULT 'received',
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_auto_repair_work_orders_code (tenant_id,product_id,branch_id,code),
  KEY idx_auto_repair_work_orders_scope (tenant_id,product_id,branch_id,status,created_at),
  CONSTRAINT fk_auto_repair_work_orders_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_auto_repair_work_orders_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_auto_repair_work_orders_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS car_wash_queue (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  code VARCHAR(60) NOT NULL,
  vehicle_plate VARCHAR(30) NOT NULL, customer_name VARCHAR(160) NOT NULL DEFAULT '', service_name VARCHAR(120) NOT NULL, package_name VARCHAR(120) NOT NULL DEFAULT '', queued_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, price BIGINT UNSIGNED NOT NULL DEFAULT 0,
  status ENUM('queued','washing','quality_check','ready','completed','canceled') NOT NULL DEFAULT 'queued',
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_car_wash_queue_code (tenant_id,product_id,branch_id,code),
  KEY idx_car_wash_queue_scope (tenant_id,product_id,branch_id,status,created_at),
  CONSTRAINT fk_car_wash_queue_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_car_wash_queue_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_car_wash_queue_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS petshop_catalog_items (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  code VARCHAR(60) NOT NULL,
  sku VARCHAR(80) NOT NULL, item_name VARCHAR(160) NOT NULL, category VARCHAR(100) NOT NULL, species VARCHAR(80) NOT NULL DEFAULT '', stock_qty DECIMAL(14,3) NOT NULL DEFAULT 0, unit_price BIGINT UNSIGNED NOT NULL DEFAULT 0,
  status ENUM('active','inactive','discontinued') NOT NULL DEFAULT 'active',
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_petshop_catalog_items_code (tenant_id,product_id,branch_id,code),
  KEY idx_petshop_catalog_items_scope (tenant_id,product_id,branch_id,status,created_at),
  CONSTRAINT fk_petshop_catalog_items_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_petshop_catalog_items_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_petshop_catalog_items_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS clinic_appointments (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  code VARCHAR(60) NOT NULL,
  provider_name VARCHAR(160) NOT NULL, starts_at DATETIME NOT NULL, duration_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 20, visit_type VARCHAR(80) NOT NULL DEFAULT 'consultation',
  status ENUM('scheduled','confirmed','checked_in','completed','canceled','no_show') NOT NULL DEFAULT 'scheduled',
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_clinic_appointments_code (tenant_id,product_id,branch_id,code),
  KEY idx_clinic_appointments_scope (tenant_id,product_id,branch_id,status,created_at),
  CONSTRAINT fk_clinic_appointments_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_clinic_appointments_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_clinic_appointments_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS veterinary_appointments (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  code VARCHAR(60) NOT NULL,
  provider_name VARCHAR(160) NOT NULL, starts_at DATETIME NOT NULL, duration_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 20, appointment_kind VARCHAR(80) NOT NULL DEFAULT 'visit',
  status ENUM('scheduled','confirmed','checked_in','completed','canceled','no_show') NOT NULL DEFAULT 'scheduled',
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_veterinary_appointments_code (tenant_id,product_id,branch_id,code),
  KEY idx_veterinary_appointments_scope (tenant_id,product_id,branch_id,status,created_at),
  CONSTRAINT fk_veterinary_appointments_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_veterinary_appointments_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_veterinary_appointments_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bakery_custom_orders (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  code VARCHAR(60) NOT NULL,
  customer_name VARCHAR(160) NOT NULL, contact_phone VARCHAR(20) NOT NULL DEFAULT '', product_name VARCHAR(160) NOT NULL, quantity DECIMAL(10,2) NOT NULL DEFAULT 1, delivery_at DATETIME NOT NULL, price BIGINT UNSIGNED NOT NULL DEFAULT 0, design_notes VARCHAR(500) NOT NULL DEFAULT '',
  status ENUM('pending','confirmed','in_production','ready','delivered','canceled') NOT NULL DEFAULT 'pending',
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_bakery_custom_orders_code (tenant_id,product_id,branch_id,code),
  KEY idx_bakery_custom_orders_scope (tenant_id,product_id,branch_id,status,created_at),
  CONSTRAINT fk_bakery_custom_orders_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_bakery_custom_orders_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_bakery_custom_orders_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS florist_orders (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  code VARCHAR(60) NOT NULL,
  customer_name VARCHAR(160) NOT NULL, contact_phone VARCHAR(20) NOT NULL DEFAULT '', occasion VARCHAR(100) NOT NULL, delivery_at DATETIME NOT NULL, message VARCHAR(500) NOT NULL DEFAULT '', price BIGINT UNSIGNED NOT NULL DEFAULT 0,
  status ENUM('pending','confirmed','preparing','ready','out_for_delivery','delivered','canceled') NOT NULL DEFAULT 'pending',
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_florist_orders_code (tenant_id,product_id,branch_id,code),
  KEY idx_florist_orders_scope (tenant_id,product_id,branch_id,status,created_at),
  CONSTRAINT fk_florist_orders_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_florist_orders_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_florist_orders_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS laundry_orders (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  code VARCHAR(60) NOT NULL,
  customer_name VARCHAR(160) NOT NULL, contact_phone VARCHAR(20) NOT NULL DEFAULT '', item_count SMALLINT UNSIGNED NOT NULL, service_type VARCHAR(80) NOT NULL, due_at DATETIME NOT NULL, total_price BIGINT UNSIGNED NOT NULL DEFAULT 0,
  status ENUM('received','sorting','washing','drying','ironing','ready','delivered','canceled') NOT NULL DEFAULT 'received',
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_laundry_orders_code (tenant_id,product_id,branch_id,code),
  KEY idx_laundry_orders_scope (tenant_id,product_id,branch_id,status,created_at),
  CONSTRAINT fk_laundry_orders_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_laundry_orders_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_laundry_orders_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS cleaning_requests (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  code VARCHAR(60) NOT NULL,
  customer_name VARCHAR(160) NOT NULL, contact_phone VARCHAR(20) NOT NULL DEFAULT '', service_address VARCHAR(500) NOT NULL, service_type VARCHAR(100) NOT NULL, scheduled_at DATETIME NOT NULL, assigned_staff VARCHAR(160) NOT NULL DEFAULT '',
  status ENUM('requested','scheduled','assigned','in_progress','completed','canceled') NOT NULL DEFAULT 'requested',
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_cleaning_requests_code (tenant_id,product_id,branch_id,code),
  KEY idx_cleaning_requests_scope (tenant_id,product_id,branch_id,status,created_at),
  CONSTRAINT fk_cleaning_requests_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_cleaning_requests_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_cleaning_requests_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS photography_projects (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  code VARCHAR(60) NOT NULL,
  customer_name VARCHAR(160) NOT NULL, contact_phone VARCHAR(20) NOT NULL DEFAULT '', package_name VARCHAR(120) NOT NULL, session_at DATETIME NOT NULL, delivery_due_at DATETIME NULL, price BIGINT UNSIGNED NOT NULL DEFAULT 0,
  status ENUM('inquiry','booked','shooting','editing','review','delivered','archived') NOT NULL DEFAULT 'inquiry',
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_photography_projects_code (tenant_id,product_id,branch_id,code),
  KEY idx_photography_projects_scope (tenant_id,product_id,branch_id,status,created_at),
  CONSTRAINT fk_photography_projects_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_photography_projects_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_photography_projects_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS event_bookings (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  code VARCHAR(60) NOT NULL,
  customer_name VARCHAR(160) NOT NULL, contact_phone VARCHAR(20) NOT NULL DEFAULT '', event_type VARCHAR(100) NOT NULL, space_name VARCHAR(120) NOT NULL, event_at DATETIME NOT NULL, guest_count SMALLINT UNSIGNED NOT NULL, quoted_price BIGINT UNSIGNED NOT NULL DEFAULT 0,
  status ENUM('inquiry','quoted','reserved','confirmed','completed','canceled') NOT NULL DEFAULT 'inquiry',
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_event_bookings_code (tenant_id,product_id,branch_id,code),
  KEY idx_event_bookings_scope (tenant_id,product_id,branch_id,status,created_at),
  CONSTRAINT fk_event_bookings_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_event_bookings_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_event_bookings_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS service_work_orders (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  tenant_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NOT NULL,
  branch_id INT UNSIGNED NOT NULL DEFAULT 0,
  code VARCHAR(60) NOT NULL,
  customer_name VARCHAR(160) NOT NULL, contact_phone VARCHAR(20) NOT NULL DEFAULT '', service_type VARCHAR(100) NOT NULL, service_location VARCHAR(500) NOT NULL, scheduled_at DATETIME NULL, assigned_technician VARCHAR(160) NOT NULL DEFAULT '', sla_due_at DATETIME NULL,
  status ENUM('requested','scheduled','assigned','in_progress','blocked','completed','canceled') NOT NULL DEFAULT 'requested',
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_service_work_orders_code (tenant_id,product_id,branch_id,code),
  KEY idx_service_work_orders_scope (tenant_id,product_id,branch_id,status,created_at),
  CONSTRAINT fk_service_work_orders_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
  CONSTRAINT fk_service_work_orders_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
  CONSTRAINT fk_service_work_orders_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO features(feature_key,name,value_type) VALUES
('gym.operations.enabled','عضویت باشگاه','boolean'),
('apparel.operations.enabled','تنوع کالای پوشاک','boolean'),
('real-estate.operations.enabled','فایل ملکی','boolean'),
('travel-agency.operations.enabled','رزرو سفر','boolean'),
('hotel.operations.enabled','رزرو اقامت','boolean'),
('auto-repair.operations.enabled','دستورکار تعمیرگاه','boolean'),
('car-wash.operations.enabled','صف کارواش','boolean'),
('pet-shop.operations.enabled','کاتالوگ پت‌شاپ','boolean'),
('clinic.operations.enabled','نوبت اداری کلینیک','boolean'),
('veterinary.operations.enabled','نوبت اداری دامپزشکی','boolean'),
('bakery.operations.enabled','سفارش سفارشی قنادی','boolean'),
('florist.operations.enabled','سفارش گل‌فروشی','boolean'),
('laundry.operations.enabled','پذیرش خشکشویی','boolean'),
('cleaning.operations.enabled','درخواست نظافت','boolean'),
('photography.operations.enabled','پروژه آتلیه','boolean'),
('event-venue.operations.enabled','رزرو تالار و رویداد','boolean'),
('service-company.operations.enabled','دستورکار شرکت خدماتی','boolean');

INSERT IGNORE INTO modules(slug,name,version,status,manifest_json) VALUES
('gym-operations','عضویت باشگاه','1.0.0','development','{"schema_version":1,"type":"industry","core_constraint":"*","industries":["gym"],"permissions":["industry.gym.view","industry.gym.manage"],"entitlements":["gym.operations.enabled"],"dependencies":[],"capabilities":[{"industry":"gym","key":"gym.memberships","mode":"provides"}],"data":{"tables":["gym_memberships"],"tenant_scoped":true,"product_scoped":true,"branch_scoped":true,"sensitive":false}}'),
('apparel-operations','تنوع کالای پوشاک','1.0.0','development','{"schema_version":1,"type":"industry","core_constraint":"*","industries":["apparel"],"permissions":["industry.apparel.view","industry.apparel.manage"],"entitlements":["apparel.operations.enabled"],"dependencies":[],"capabilities":[{"industry":"apparel","key":"apparel.catalog","mode":"provides"}],"data":{"tables":["apparel_variants"],"tenant_scoped":true,"product_scoped":true,"branch_scoped":true,"sensitive":false}}'),
('real-estate-operations','فایل ملکی','1.0.0','development','{"schema_version":1,"type":"industry","core_constraint":"*","industries":["real-estate"],"permissions":["industry.real-estate.view","industry.real-estate.manage"],"entitlements":["real-estate.operations.enabled"],"dependencies":[],"capabilities":[{"industry":"real-estate","key":"real_estate.listings","mode":"provides"}],"data":{"tables":["real_estate_listings"],"tenant_scoped":true,"product_scoped":true,"branch_scoped":true,"sensitive":false}}'),
('travel-agency-operations','رزرو سفر','1.0.0','development','{"schema_version":1,"type":"industry","core_constraint":"*","industries":["travel-agency"],"permissions":["industry.travel-agency.view","industry.travel-agency.manage"],"entitlements":["travel-agency.operations.enabled"],"dependencies":[],"capabilities":[{"industry":"travel-agency","key":"travel.bookings","mode":"provides"}],"data":{"tables":["travel_bookings"],"tenant_scoped":true,"product_scoped":true,"branch_scoped":true,"sensitive":false}}'),
('hotel-operations','رزرو اقامت','1.0.0','development','{"schema_version":1,"type":"industry","core_constraint":"*","industries":["hotel"],"permissions":["industry.hotel.view","industry.hotel.manage"],"entitlements":["hotel.operations.enabled"],"dependencies":[],"capabilities":[{"industry":"hotel","key":"hotel.reservations","mode":"provides"}],"data":{"tables":["hotel_reservations"],"tenant_scoped":true,"product_scoped":true,"branch_scoped":true,"sensitive":false}}'),
('auto-repair-operations','دستورکار تعمیرگاه','1.0.0','development','{"schema_version":1,"type":"industry","core_constraint":"*","industries":["auto-repair"],"permissions":["industry.auto-repair.view","industry.auto-repair.manage"],"entitlements":["auto-repair.operations.enabled"],"dependencies":[],"capabilities":[{"industry":"auto-repair","key":"workshop.work-orders","mode":"provides"}],"data":{"tables":["auto_repair_work_orders"],"tenant_scoped":true,"product_scoped":true,"branch_scoped":true,"sensitive":false}}'),
('car-wash-operations','صف کارواش','1.0.0','development','{"schema_version":1,"type":"industry","core_constraint":"*","industries":["car-wash"],"permissions":["industry.car-wash.view","industry.car-wash.manage"],"entitlements":["car-wash.operations.enabled"],"dependencies":[],"capabilities":[{"industry":"car-wash","key":"carwash.queue","mode":"provides"}],"data":{"tables":["car_wash_queue"],"tenant_scoped":true,"product_scoped":true,"branch_scoped":true,"sensitive":false}}'),
('pet-shop-operations','کاتالوگ پت‌شاپ','1.0.0','development','{"schema_version":1,"type":"industry","core_constraint":"*","industries":["pet-shop"],"permissions":["industry.pet-shop.view","industry.pet-shop.manage"],"entitlements":["pet-shop.operations.enabled"],"dependencies":[],"capabilities":[{"industry":"pet-shop","key":"petshop.catalog","mode":"provides"}],"data":{"tables":["petshop_catalog_items"],"tenant_scoped":true,"product_scoped":true,"branch_scoped":true,"sensitive":false}}'),
('clinic-operations','نوبت اداری کلینیک','1.0.0','development','{"schema_version":1,"type":"industry","core_constraint":"*","industries":["clinic"],"permissions":["industry.clinic.view","industry.clinic.manage"],"entitlements":["clinic.operations.enabled"],"dependencies":[],"capabilities":[{"industry":"clinic","key":"clinic.appointments","mode":"provides"}],"data":{"tables":["clinic_appointments"],"tenant_scoped":true,"product_scoped":true,"branch_scoped":true,"sensitive":false}}'),
('veterinary-operations','نوبت اداری دامپزشکی','1.0.0','development','{"schema_version":1,"type":"industry","core_constraint":"*","industries":["veterinary"],"permissions":["industry.veterinary.view","industry.veterinary.manage"],"entitlements":["veterinary.operations.enabled"],"dependencies":[],"capabilities":[{"industry":"veterinary","key":"veterinary.visits","mode":"provides"}],"data":{"tables":["veterinary_appointments"],"tenant_scoped":true,"product_scoped":true,"branch_scoped":true,"sensitive":false}}'),
('bakery-operations','سفارش سفارشی قنادی','1.0.0','development','{"schema_version":1,"type":"industry","core_constraint":"*","industries":["bakery"],"permissions":["industry.bakery.view","industry.bakery.manage"],"entitlements":["bakery.operations.enabled"],"dependencies":[],"capabilities":[{"industry":"bakery","key":"bakery.custom-orders","mode":"provides"}],"data":{"tables":["bakery_custom_orders"],"tenant_scoped":true,"product_scoped":true,"branch_scoped":true,"sensitive":false}}'),
('florist-operations','سفارش گل‌فروشی','1.0.0','development','{"schema_version":1,"type":"industry","core_constraint":"*","industries":["florist"],"permissions":["industry.florist.view","industry.florist.manage"],"entitlements":["florist.operations.enabled"],"dependencies":[],"capabilities":[{"industry":"florist","key":"florist.orders","mode":"provides"}],"data":{"tables":["florist_orders"],"tenant_scoped":true,"product_scoped":true,"branch_scoped":true,"sensitive":false}}'),
('laundry-operations','پذیرش خشکشویی','1.0.0','development','{"schema_version":1,"type":"industry","core_constraint":"*","industries":["laundry"],"permissions":["industry.laundry.view","industry.laundry.manage"],"entitlements":["laundry.operations.enabled"],"dependencies":[],"capabilities":[{"industry":"laundry","key":"laundry.intake","mode":"provides"}],"data":{"tables":["laundry_orders"],"tenant_scoped":true,"product_scoped":true,"branch_scoped":true,"sensitive":false}}'),
('cleaning-operations','درخواست نظافت','1.0.0','development','{"schema_version":1,"type":"industry","core_constraint":"*","industries":["cleaning"],"permissions":["industry.cleaning.view","industry.cleaning.manage"],"entitlements":["cleaning.operations.enabled"],"dependencies":[],"capabilities":[{"industry":"cleaning","key":"cleaning.requests","mode":"provides"}],"data":{"tables":["cleaning_requests"],"tenant_scoped":true,"product_scoped":true,"branch_scoped":true,"sensitive":false}}'),
('photography-operations','پروژه آتلیه','1.0.0','development','{"schema_version":1,"type":"industry","core_constraint":"*","industries":["photography"],"permissions":["industry.photography.view","industry.photography.manage"],"entitlements":["photography.operations.enabled"],"dependencies":[],"capabilities":[{"industry":"photography","key":"studio.projects","mode":"provides"}],"data":{"tables":["photography_projects"],"tenant_scoped":true,"product_scoped":true,"branch_scoped":true,"sensitive":false}}'),
('event-venue-operations','رزرو تالار و رویداد','1.0.0','development','{"schema_version":1,"type":"industry","core_constraint":"*","industries":["event-venue"],"permissions":["industry.event-venue.view","industry.event-venue.manage"],"entitlements":["event-venue.operations.enabled"],"dependencies":[],"capabilities":[{"industry":"event-venue","key":"events.bookings","mode":"provides"}],"data":{"tables":["event_bookings"],"tenant_scoped":true,"product_scoped":true,"branch_scoped":true,"sensitive":false}}'),
('service-company-operations','دستورکار شرکت خدماتی','1.0.0','development','{"schema_version":1,"type":"industry","core_constraint":"*","industries":["service-company"],"permissions":["industry.service-company.view","industry.service-company.manage"],"entitlements":["service-company.operations.enabled"],"dependencies":[],"capabilities":[{"industry":"service-company","key":"fieldservice.work-orders","mode":"provides"}],"data":{"tables":["service_work_orders"],"tenant_scoped":true,"product_scoped":true,"branch_scoped":true,"sensitive":false}}');

INSERT IGNORE INTO module_versions(module_id,version,core_constraint,manifest_json,manifest_checksum,status)
SELECT id,version,'*',manifest_json,SHA2(CAST(manifest_json AS CHAR),256),status FROM modules WHERE slug IN ('gym-operations','apparel-operations','real-estate-operations','travel-agency-operations','hotel-operations','auto-repair-operations','car-wash-operations','pet-shop-operations','clinic-operations','veterinary-operations','bakery-operations','florist-operations','laundry-operations','cleaning-operations','photography-operations','event-venue-operations','service-company-operations');

INSERT IGNORE INTO permissions(slug,name) VALUES
('industry.gym.view','مشاهده عملیات gym'),
('industry.gym.manage','مدیریت عملیات gym'),
('industry.apparel.view','مشاهده عملیات apparel'),
('industry.apparel.manage','مدیریت عملیات apparel'),
('industry.real-estate.view','مشاهده عملیات real-estate'),
('industry.real-estate.manage','مدیریت عملیات real-estate'),
('industry.travel-agency.view','مشاهده عملیات travel-agency'),
('industry.travel-agency.manage','مدیریت عملیات travel-agency'),
('industry.hotel.view','مشاهده عملیات hotel'),
('industry.hotel.manage','مدیریت عملیات hotel'),
('industry.auto-repair.view','مشاهده عملیات auto-repair'),
('industry.auto-repair.manage','مدیریت عملیات auto-repair'),
('industry.car-wash.view','مشاهده عملیات car-wash'),
('industry.car-wash.manage','مدیریت عملیات car-wash'),
('industry.pet-shop.view','مشاهده عملیات pet-shop'),
('industry.pet-shop.manage','مدیریت عملیات pet-shop'),
('industry.clinic.view','مشاهده عملیات clinic'),
('industry.clinic.manage','مدیریت عملیات clinic'),
('industry.veterinary.view','مشاهده عملیات veterinary'),
('industry.veterinary.manage','مدیریت عملیات veterinary'),
('industry.bakery.view','مشاهده عملیات bakery'),
('industry.bakery.manage','مدیریت عملیات bakery'),
('industry.florist.view','مشاهده عملیات florist'),
('industry.florist.manage','مدیریت عملیات florist'),
('industry.laundry.view','مشاهده عملیات laundry'),
('industry.laundry.manage','مدیریت عملیات laundry'),
('industry.cleaning.view','مشاهده عملیات cleaning'),
('industry.cleaning.manage','مدیریت عملیات cleaning'),
('industry.photography.view','مشاهده عملیات photography'),
('industry.photography.manage','مدیریت عملیات photography'),
('industry.event-venue.view','مشاهده عملیات event-venue'),
('industry.event-venue.manage','مدیریت عملیات event-venue'),
('industry.service-company.view','مشاهده عملیات service-company'),
('industry.service-company.manage','مدیریت عملیات service-company');

INSERT IGNORE INTO module_permissions(module_id,permission_id)
SELECT m.id,p.id FROM modules m JOIN permissions p ON p.slug IN (CONCAT('industry.',REPLACE(m.slug,'-operations',''),'.view'),CONCAT('industry.',REPLACE(m.slug,'-operations',''),'.manage'))
WHERE m.slug IN ('gym-operations','apparel-operations','real-estate-operations','travel-agency-operations','hotel-operations','auto-repair-operations','car-wash-operations','pet-shop-operations','clinic-operations','veterinary-operations','bakery-operations','florist-operations','laundry-operations','cleaning-operations','photography-operations','event-venue-operations','service-company-operations');

INSERT IGNORE INTO role_permissions(role_id,permission_id)
SELECT r.id,p.id FROM roles r JOIN permissions p ON (p.slug LIKE 'industry.%.view' OR p.slug LIKE 'industry.%.manage')
WHERE r.tenant_id IS NULL AND r.slug IN ('owner','manager');
INSERT IGNORE INTO role_permissions(role_id,permission_id)
SELECT r.id,p.id FROM roles r JOIN permissions p ON p.slug LIKE 'industry.%.view'
WHERE r.tenant_id IS NULL AND r.slug='staff';

INSERT IGNORE INTO module_entitlements(module_id,feature_key,is_required)
SELECT m.id,f.feature_key,1 FROM modules m JOIN features f ON f.feature_key=CONCAT(REPLACE(m.slug,'-operations',''),'.operations.enabled')
WHERE m.slug IN ('gym-operations','apparel-operations','real-estate-operations','travel-agency-operations','hotel-operations','auto-repair-operations','car-wash-operations','pet-shop-operations','clinic-operations','veterinary-operations','bakery-operations','florist-operations','laundry-operations','cleaning-operations','photography-operations','event-venue-operations','service-company-operations');

INSERT IGNORE INTO industry_modules(industry_id,module_id,requirement,enabled_by_default,sort_order)
SELECT i.id,m.id,'required',1,10 FROM industries i JOIN modules m ON m.slug=CONCAT(i.slug,'-operations')
WHERE i.slug IN ('gym','apparel','real-estate','travel-agency','hotel','auto-repair','car-wash','pet-shop','clinic','veterinary','bakery','florist','laundry','cleaning','photography','event-venue','service-company');

INSERT IGNORE INTO product_modules(product_id,module_id,is_required,version_constraint,is_enabled,config_json)
SELECT p.id,m.id,1,'^1.0.0',1,NULL FROM saas_products p JOIN modules m ON m.slug=CONCAT((SELECT i.slug FROM industries i WHERE i.id=p.industry_id),'-operations')
WHERE p.slug IN ('gym-management','apparel-management','real-estate-management','travel-agency-management','hotel-management','auto-repair-management','car-wash-management','pet-shop-management','clinic-management','veterinary-management','bakery-management','florist-management','laundry-management','cleaning-management','photography-management','event-venue-management','field-service-management');

INSERT IGNORE INTO module_capabilities(module_id,capability_id,capability_mode)
SELECT m.id,c.id,'provides' FROM modules m JOIN industries i ON i.slug=REPLACE(m.slug,'-operations','')
JOIN industry_capabilities c ON c.industry_id=i.id AND c.capability_key IN ('gym.memberships','apparel.catalog','real_estate.listings','travel.bookings','hotel.reservations','workshop.work-orders','carwash.queue','petshop.catalog','clinic.appointments','veterinary.visits','bakery.custom-orders','florist.orders','laundry.intake','cleaning.requests','studio.projects','events.bookings','fieldservice.work-orders')
WHERE m.slug IN ('gym-operations','apparel-operations','real-estate-operations','travel-agency-operations','hotel-operations','auto-repair-operations','car-wash-operations','pet-shop-operations','clinic-operations','veterinary-operations','bakery-operations','florist-operations','laundry-operations','cleaning-operations','photography-operations','event-venue-operations','service-company-operations');

UPDATE industry_capabilities SET delivery_status='available'
WHERE capability_key IN ('gym.memberships','apparel.catalog','real_estate.listings','travel.bookings','hotel.reservations','workshop.work-orders','carwash.queue','petshop.catalog','clinic.appointments','veterinary.visits','bakery.custom-orders','florist.orders','laundry.intake','cleaning.requests','studio.projects','events.bookings','fieldservice.work-orders');
