-- Phase 3: industry capability registry, module composition and versioned manifests.
-- Additive only. Existing module/product rows and customer data are preserved.

SET @menuchi_ddl = IF(
    (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='product_modules' AND column_name='version_constraint')=0,
    'ALTER TABLE product_modules ADD COLUMN version_constraint VARCHAR(80) NOT NULL DEFAULT ''*''',
    'SELECT 1'
);
PREPARE menuchi_stmt FROM @menuchi_ddl;
EXECUTE menuchi_stmt;
DEALLOCATE PREPARE menuchi_stmt;

SET @menuchi_ddl = IF(
    (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='product_modules' AND column_name='is_enabled')=0,
    'ALTER TABLE product_modules ADD COLUMN is_enabled TINYINT(1) NOT NULL DEFAULT 1',
    'SELECT 1'
);
PREPARE menuchi_stmt FROM @menuchi_ddl;
EXECUTE menuchi_stmt;
DEALLOCATE PREPARE menuchi_stmt;

SET @menuchi_ddl = IF(
    (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='product_modules' AND column_name='config_json')=0,
    'ALTER TABLE product_modules ADD COLUMN config_json JSON NULL',
    'SELECT 1'
);
PREPARE menuchi_stmt FROM @menuchi_ddl;
EXECUTE menuchi_stmt;
DEALLOCATE PREPARE menuchi_stmt;

CREATE TABLE IF NOT EXISTS module_versions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    module_id INT UNSIGNED NOT NULL,
    version VARCHAR(30) NOT NULL,
    core_constraint VARCHAR(80) NOT NULL DEFAULT '*',
    manifest_json JSON NOT NULL,
    manifest_checksum CHAR(64) NOT NULL,
    status ENUM('development','testing','published','disabled') NOT NULL DEFAULT 'development',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_module_versions_module_version (module_id, version),
    KEY idx_module_versions_status (status),
    CONSTRAINT fk_module_versions_module FOREIGN KEY (module_id) REFERENCES modules(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS module_dependencies (
    module_version_id BIGINT UNSIGNED NOT NULL,
    dependency_module_id INT UNSIGNED NOT NULL,
    version_constraint VARCHAR(80) NOT NULL DEFAULT '*',
    dependency_type ENUM('required','optional','conflicts') NOT NULL DEFAULT 'required',
    PRIMARY KEY (module_version_id, dependency_module_id),
    KEY idx_module_dependencies_target (dependency_module_id),
    CONSTRAINT fk_module_dependencies_version FOREIGN KEY (module_version_id) REFERENCES module_versions(id) ON DELETE CASCADE,
    CONSTRAINT fk_module_dependencies_module FOREIGN KEY (dependency_module_id) REFERENCES modules(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS module_permissions (
    module_id INT UNSIGNED NOT NULL,
    permission_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (module_id, permission_id),
    CONSTRAINT fk_module_permissions_module FOREIGN KEY (module_id) REFERENCES modules(id) ON DELETE CASCADE,
    CONSTRAINT fk_module_permissions_permission FOREIGN KEY (permission_id) REFERENCES permissions(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS module_entitlements (
    module_id INT UNSIGNED NOT NULL,
    feature_key VARCHAR(120) NOT NULL,
    is_required TINYINT(1) NOT NULL DEFAULT 1,
    PRIMARY KEY (module_id, feature_key),
    CONSTRAINT fk_module_entitlements_module FOREIGN KEY (module_id) REFERENCES modules(id) ON DELETE CASCADE,
    CONSTRAINT fk_module_entitlements_feature FOREIGN KEY (feature_key) REFERENCES features(feature_key) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS industry_modules (
    industry_id INT UNSIGNED NOT NULL,
    module_id INT UNSIGNED NOT NULL,
    requirement ENUM('required','recommended','optional') NOT NULL DEFAULT 'optional',
    enabled_by_default TINYINT(1) NOT NULL DEFAULT 0,
    config_schema_json JSON NULL,
    sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (industry_id, module_id),
    CONSTRAINT fk_industry_modules_industry FOREIGN KEY (industry_id) REFERENCES industries(id) ON DELETE CASCADE,
    CONSTRAINT fk_industry_modules_module FOREIGN KEY (module_id) REFERENCES modules(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS industry_capabilities (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    industry_id INT UNSIGNED NOT NULL,
    capability_key VARCHAR(120) NOT NULL,
    name VARCHAR(120) NOT NULL,
    description VARCHAR(500) NOT NULL DEFAULT '',
    capability_group VARCHAR(60) NOT NULL DEFAULT 'operations',
    delivery_status ENUM('planned','available','deprecated') NOT NULL DEFAULT 'planned',
    entitlement_key VARCHAR(120) NULL,
    metadata_json JSON NULL,
    sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_industry_capabilities_key (industry_id, capability_key),
    KEY idx_industry_capabilities_status (industry_id, delivery_status),
    KEY idx_industry_capabilities_entitlement (entitlement_key),
    CONSTRAINT fk_industry_capabilities_industry FOREIGN KEY (industry_id) REFERENCES industries(id) ON DELETE CASCADE,
    CONSTRAINT fk_industry_capabilities_entitlement FOREIGN KEY (entitlement_key) REFERENCES features(feature_key) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS module_capabilities (
    module_id INT UNSIGNED NOT NULL,
    capability_id BIGINT UNSIGNED NOT NULL,
    capability_mode ENUM('provides','extends','requires') NOT NULL DEFAULT 'provides',
    PRIMARY KEY (module_id, capability_id),
    CONSTRAINT fk_module_capabilities_module FOREIGN KEY (module_id) REFERENCES modules(id) ON DELETE CASCADE,
    CONSTRAINT fk_module_capabilities_capability FOREIGN KEY (capability_id) REFERENCES industry_capabilities(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tenant_module_settings (
    tenant_id INT UNSIGNED NOT NULL,
    product_id INT UNSIGNED NOT NULL,
    module_id INT UNSIGNED NOT NULL,
    branch_id INT UNSIGNED NOT NULL DEFAULT 0,
    settings_json JSON NOT NULL,
    version INT UNSIGNED NOT NULL DEFAULT 1,
    updated_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (tenant_id, product_id, module_id, branch_id),
    KEY idx_tenant_module_settings_branch (tenant_id, branch_id),
    CONSTRAINT fk_tenant_module_settings_tenant FOREIGN KEY (tenant_id) REFERENCES tenants(id) ON DELETE CASCADE,
    CONSTRAINT fk_tenant_module_settings_product FOREIGN KEY (product_id) REFERENCES saas_products(id) ON DELETE CASCADE,
    CONSTRAINT fk_tenant_module_settings_module FOREIGN KEY (module_id) REFERENCES modules(id) ON DELETE RESTRICT,
    CONSTRAINT fk_tenant_module_settings_updated_by FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Preserve the existing registry as the first immutable version record.
INSERT IGNORE INTO module_versions
    (module_id, version, core_constraint, manifest_json, manifest_checksum, status)
SELECT id, version, '*', manifest_json, SHA2(CAST(manifest_json AS CHAR), 256), status
FROM modules;

-- Register one development product per known industry. These are catalog entries,
-- not a claim that the products or their commercial plans are ready for sale.
INSERT IGNORE INTO saas_products (industry_id, slug, name, description, status, sort_order)
SELECT i.id, p.slug, p.name, p.description, 'development', p.sort_order
FROM (
    SELECT 'restaurant' industry_slug,'restaurant-management' slug,'مدیریت رستوران و فست‌فود' name,'محصول صنفی رستوران و فست‌فود' description,10 sort_order
    UNION ALL SELECT 'cafe','cafe-management','مدیریت کافه','محصول صنفی کافه',20
    UNION ALL SELECT 'education','education-management','مدیریت آموزشگاه و مدرسه','محصول صنفی آموزش و آموزشگاه',30
    UNION ALL SELECT 'salon','salon-management','مدیریت سالن زیبایی','محصول صنفی سالن زیبایی و آرایشگاه',40
    UNION ALL SELECT 'gym','gym-management','مدیریت باشگاه ورزشی','محصول صنفی باشگاه و مجموعه ورزشی',50
    UNION ALL SELECT 'clinic','clinic-management','مدیریت کلینیک','محصول اداری کلینیک و مرکز درمانی؛ بدون فرض پیاده‌سازی پرونده پزشکی',60
    UNION ALL SELECT 'apparel','apparel-management','مدیریت فروشگاه پوشاک','محصول صنفی خرده‌فروشی پوشاک',70
    UNION ALL SELECT 'real-estate','real-estate-management','مدیریت املاک','محصول صنفی مشاوران املاک',80
    UNION ALL SELECT 'travel-agency','travel-agency-management','مدیریت آژانس مسافرتی','محصول صنفی آژانس مسافرتی',90
    UNION ALL SELECT 'hotel','hotel-management','مدیریت هتل و اقامتگاه','محصول صنفی اقامت و هتلداری',100
    UNION ALL SELECT 'auto-repair','auto-repair-management','مدیریت تعمیرگاه خودرو','محصول صنفی تعمیرگاه و خدمات خودرو',110
    UNION ALL SELECT 'car-wash','car-wash-management','مدیریت کارواش','محصول صنفی کارواش',120
    UNION ALL SELECT 'pet-shop','pet-shop-management','مدیریت پت‌شاپ','محصول صنفی فروشگاه حیوانات خانگی',130
    UNION ALL SELECT 'veterinary','veterinary-management','مدیریت دامپزشکی','محصول صنفی کلینیک دامپزشکی؛ داده درمانی نیازمند سیاست مستقل',140
    UNION ALL SELECT 'bakery','bakery-management','مدیریت قنادی و شیرینی‌فروشی','محصول صنفی قنادی و تولید سفارشی',150
    UNION ALL SELECT 'florist','florist-management','مدیریت گل‌فروشی','محصول صنفی گل‌فروشی و سفارش مناسبتی',160
    UNION ALL SELECT 'laundry','laundry-management','مدیریت خشکشویی','محصول صنفی پذیرش و گردش کار خشکشویی',170
    UNION ALL SELECT 'cleaning','cleaning-management','مدیریت خدمات نظافت','محصول صنفی زمان‌بندی و اجرای خدمات نظافت',180
    UNION ALL SELECT 'photography','photography-management','مدیریت آتلیه عکاسی','محصول صنفی پروژه و رزرو آتلیه',190
    UNION ALL SELECT 'event-venue','event-venue-management','مدیریت تالار و تشریفات','محصول صنفی رویداد، سالن و خدمات',200
    UNION ALL SELECT 'service-company','field-service-management','مدیریت شرکت خدماتی','محصول صنفی درخواست کار و عملیات میدانی',210
) p
JOIN industries i ON i.slug = p.industry_slug;

-- Capability registry is intentionally marked planned until a real module implements it.
INSERT IGNORE INTO industry_capabilities
    (industry_id, capability_key, name, description, capability_group, delivery_status, sort_order)
SELECT i.id, c.capability_key, c.name, c.description, c.capability_group, 'planned', c.sort_order
FROM (
    SELECT 'restaurant' industry_slug,'restaurant.orders' capability_key,'مدیریت سفارش' name,'ثبت، پیگیری و گردش وضعیت سفارش‌های رستوران' description,'operations' capability_group,10 sort_order
    UNION ALL SELECT 'restaurant','restaurant.tables','مدیریت میز','میزها، ظرفیت و سرویس حضوری','operations',20
    UNION ALL SELECT 'restaurant','restaurant.kitchen','گردش آشپزخانه','آماده‌سازی، صف و تحویل سفارش','workflow',30
    UNION ALL SELECT 'cafe','cafe.orders','سفارش کافه','سفارش حضوری، بیرون‌بر و پیش‌سفارش','operations',10
    UNION ALL SELECT 'cafe','cafe.menu','منوی کافه','منو، دسته‌بندی و آیتم‌های نوشیدنی و خوراکی','catalog',20
    UNION ALL SELECT 'cafe','cafe.ingredients','مواد اولیه','رسپی و مصرف مواد اولیه','inventory',30
    UNION ALL SELECT 'education','education.students','هنرجو و دانش‌آموز','ثبت‌نام و پرونده آموزشی','records',10
    UNION ALL SELECT 'education','education.courses','دوره و کلاس','دوره، ترم، کلاس و ظرفیت','scheduling',20
    UNION ALL SELECT 'education','education.attendance','حضور و غیاب','ثبت حضور و گزارش آموزشی','workflow',30
    UNION ALL SELECT 'salon','salon.appointments','نوبت‌دهی','تقویم و مدیریت نوبت خدمات','scheduling',10
    UNION ALL SELECT 'salon','salon.staff','متخصصان','تخصص، شیفت و تخصیص ارائه‌دهنده خدمت','people',20
    UNION ALL SELECT 'salon','salon.commissions','کمیسیون','محاسبه سهم متخصصان','finance',30
    UNION ALL SELECT 'gym','gym.memberships','عضویت ورزشی','قرارداد عضویت و اعتبار جلسات','membership',10
    UNION ALL SELECT 'gym','gym.classes','کلاس و سانس','ظرفیت کلاس و برنامه سانس‌ها','scheduling',20
    UNION ALL SELECT 'gym','gym.checkins','ورود اعضا','کنترل حضور و اعتبار عضویت','workflow',30
    UNION ALL SELECT 'clinic','clinic.appointments','نوبت و پذیرش','نوبت‌دهی و پذیرش اداری؛ نه پرونده پزشکی','scheduling',10
    UNION ALL SELECT 'clinic','clinic.providers','پزشک و شیفت','مدیریت ارائه‌دهنده خدمت و برنامه حضور','people',20
    UNION ALL SELECT 'clinic','clinic.consent','کنترل داده حساس','الزامات دسترسی و ثبت ممیزی برای داده حساس','security',30
    UNION ALL SELECT 'apparel','apparel.catalog','کالا و تنوع','کالا، سایز، رنگ و SKU','catalog',10
    UNION ALL SELECT 'apparel','apparel.inventory','موجودی و انبار','موجودی، انتقال و شمارش','inventory',20
    UNION ALL SELECT 'apparel','apparel.returns','مرجوعی','مرجوعی و تعویض کالا','workflow',30
    UNION ALL SELECT 'real-estate','real_estate.listings','فایل ملک','مشخصات و وضعیت فایل‌های ملکی','records',10
    UNION ALL SELECT 'real-estate','real_estate.leads','سرنخ و پیگیری','مدیریت سرنخ، تماس و مذاکره','crm',20
    UNION ALL SELECT 'real-estate','real_estate.viewings','بازدید ملک','زمان‌بندی بازدید و نتیجه آن','scheduling',30
    UNION ALL SELECT 'travel-agency','travel.bookings','رزرو سفر','رزرو تور، بلیت و خدمات سفر','booking',10
    UNION ALL SELECT 'travel-agency','travel.passengers','مسافران','اطلاعات مسافر و همراهان','records',20
    UNION ALL SELECT 'travel-agency','travel.documents','مدارک سفر','مدیریت مدارک و مهلت‌های مرتبط','documents',30
    UNION ALL SELECT 'hotel','hotel.rooms','اتاق و ظرفیت','تعریف اتاق، نوع و ظرفیت اقامت','inventory',10
    UNION ALL SELECT 'hotel','hotel.reservations','رزرو اقامت','رزرو، ورود و خروج مهمان','booking',20
    UNION ALL SELECT 'hotel','hotel.guest-services','خدمات مهمان','درخواست‌ها و خدمات حین اقامت','workflow',30
    UNION ALL SELECT 'auto-repair','workshop.vehicles','خودرو و پذیرش','پروفایل خودرو و پذیرش تعمیرگاه','records',10
    UNION ALL SELECT 'auto-repair','workshop.work-orders','دستورکار','تشخیص، عملیات و تأیید خدمت','workflow',20
    UNION ALL SELECT 'auto-repair','workshop.parts','قطعات','قطعات مصرفی و موجودی','inventory',30
    UNION ALL SELECT 'car-wash','carwash.queue','صف خدمات','صف و نوبت خودروها','workflow',10
    UNION ALL SELECT 'car-wash','carwash.services','خدمات و بسته‌ها','تعریف خدمت و بسته شست‌وشو','catalog',20
    UNION ALL SELECT 'car-wash','carwash.credits','اعتبار مشتری','اعتبار و دفعات استفاده از بسته','membership',30
    UNION ALL SELECT 'pet-shop','petshop.catalog','کالاهای حیوانات','کالا، دسته‌بندی و مشخصات محصول','catalog',10
    UNION ALL SELECT 'pet-shop','petshop.inventory','موجودی فروشگاه','موجودی و تأمین کالا','inventory',20
    UNION ALL SELECT 'pet-shop','petshop.orders','سفارش فروشگاه','سفارش و تحویل کالا','operations',30
    UNION ALL SELECT 'veterinary','veterinary.patients','حیوان و سرپرست','پروفایل حیوان و سرپرست آن','records',10
    UNION ALL SELECT 'veterinary','veterinary.visits','مراجعه دامپزشکی','نوبت و سوابق مراجعه با دسترسی محدود','workflow',20
    UNION ALL SELECT 'veterinary','veterinary.medical-records','پرونده درمانی','داده درمانی حساس با سیاست امنیتی مستقل','sensitive-data',30
    UNION ALL SELECT 'bakery','bakery.custom-orders','سفارش سفارشی','سفارش کیک و محصولات سفارشی با موعد تحویل','booking',10
    UNION ALL SELECT 'bakery','bakery.production','برنامه تولید','برنامه تولید و ظرفیت آماده‌سازی','workflow',20
    UNION ALL SELECT 'bakery','bakery.ingredients','مواد اولیه','مواد اولیه و مصرف تولید','inventory',30
    UNION ALL SELECT 'florist','florist.orders','سفارش گل','سفارش ترکیبی و شخصی‌سازی‌شده','operations',10
    UNION ALL SELECT 'florist','florist.occasions','مناسبت‌ها','مناسبت، پیام و زمان تحویل','booking',20
    UNION ALL SELECT 'florist','florist.delivery','تحویل سفارش','آدرس و وضعیت تحویل','workflow',30
    UNION ALL SELECT 'laundry','laundry.intake','پذیرش اقلام','ثبت اقلام، تعداد و رسید پذیرش','records',10
    UNION ALL SELECT 'laundry','laundry.processing','مراحل پردازش','گردش کار شست‌وشو و آماده‌سازی','workflow',20
    UNION ALL SELECT 'laundry','laundry.delivery','تحویل سفارش','آماده‌سازی و تحویل به مشتری','operations',30
    UNION ALL SELECT 'cleaning','cleaning.requests','درخواست خدمت','ثبت درخواست، محل و نوع خدمت','operations',10
    UNION ALL SELECT 'cleaning','cleaning.scheduling','زمان‌بندی نیرو','برنامه‌ریزی نیرو و زمان اجرا','scheduling',20
    UNION ALL SELECT 'cleaning','cleaning.checklists','چک‌لیست اجرا','چک‌لیست کیفیت و تأیید انجام کار','workflow',30
    UNION ALL SELECT 'photography','studio.projects','پروژه عکاسی','پروژه، مشتری و مراحل تحویل','records',10
    UNION ALL SELECT 'photography','studio.bookings','رزرو جلسه','تقویم و رزرو عکاسی','scheduling',20
    UNION ALL SELECT 'photography','studio.deliverables','فایل و خروجی','مدیریت فایل و تحویل امن خروجی','files',30
    UNION ALL SELECT 'event-venue','events.bookings','رزرو رویداد','تاریخ، سالن و رزرو رویداد','booking',10
    UNION ALL SELECT 'event-venue','events.packages','پکیج خدمات','خدمات، پکیج و منابع رویداد','catalog',20
    UNION ALL SELECT 'event-venue','events.contracts','قرارداد رویداد','قرارداد و تعهدات سفارش','documents',30
    UNION ALL SELECT 'service-company','fieldservice.work-orders','درخواست و دستورکار','درخواست مشتری و تخصیص تکنسین','workflow',10
    UNION ALL SELECT 'service-company','fieldservice.dispatch','اعزام نیرو','برنامه‌ریزی و اعزام نیروی میدانی','scheduling',20
    UNION ALL SELECT 'service-company','fieldservice.sla','SLA و گزارش','تعهد زمانی و گزارش اجرای خدمت','reporting',30
) c
JOIN industries i ON i.slug = c.industry_slug;
