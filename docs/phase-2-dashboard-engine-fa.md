# فاز ۲ — Dashboard Engine

> وضعیت: In Progress — زیرساخت اصلی اضافه شده، اما فاز تا عبور از تست‌های CI و تکمیل ادغام UI پذیرفته‌شده محسوب نمی‌شود.

## پیاده‌سازی‌های این Branch

- **Configuration Contract:** فایل JSON نسخه‌دار برای هر محصول؛ اعتبارسنجی شناسه، نام، Route داخلی، شناسه‌های یکتا، Theme، Navigation، Page و Widget. فایل بیش از ۲۵۶KB رد می‌شود و JSON به‌عنوان کد اجرا نمی‌شود.
- **Layout Engine:** تبدیل Layout پیکربندی به قرارداد محدود و allow-list شده؛ RTL و Responsive پیش‌فرض هستند و فقط گزینه‌های Sidebar و عرض محتوا پذیرفته می‌شوند.
- **Navigation:** فیلتر منو با Permission و Entitlement در Backend.
- **Page Engine:** تطبیق مسیر داخلی با Page ثبت‌شده و خروجی صریح not_found؛ هیچ Handler دلخواهی از JSON اجرا نمی‌شود.
- **Widget Engine:** ثبت Provider فقط در کد سمت سرور؛ JSON فقط نوع Widget و metadata را مشخص می‌کند. Permission و Entitlement هر Widget پیش از اجرای Provider بررسی می‌شوند. خطای Provider جزئیات داخلی را افشا نمی‌کند.
- **Theme:** تبدیل توکن‌های رنگ Hex مجاز به CSS variables؛ CSS یا URL دلخواه قابل تزریق نیست.
- **API Integration:** Endpoint احراز هویت‌شده `GET /api/index.php/tenant/products/{productId}/dashboard` که محصول، Tenant، اشتراک فعال و مجوزها را سمت سرور بررسی می‌کند. کلاینت JS درخواست GET را deduplicate می‌کند و خطاهای 401/403/419 را تفکیک می‌کند؛ برای Mutation توکن CSRF را از meta می‌خواند.
- **نمونه محصول:** دو Manifest مستقل برای `restaurant-management` و `salon-management` با Schema مشترک.
- **Shell Assets:** فایل‌های CSS/JS موتور در Layout فعلی پنل بارگذاری می‌شوند.
- **SaaS Preview UI:** مسیرهای `saas/{industry}` در صورت وجود Manifest معتبر، رابط Sidebar/Page/Widget را از همان JSON رندر می‌کنند؛ دو محصول رستوران و سالن زیبایی فعلاً نمونه قابل مشاهده دارند.
- **Preview Data Boundary:** مقادیر نمودار، آمار، فعالیت و جدول در این رابط صرفاً Fixture ثابت هستند؛ این صفحه هیچ داده Tenant/Branch یا سرویس عملیاتی را نمی‌خواند و جایگزین داشبورد احراز هویت‌شده نیست.
- **Preview Test:** تست `tests/Unit/DashboardPreviewViewTest.php` ساختار RTL، بارگذاری CSS، عنوان صفحه و برچسب داده آزمایشی را بررسی می‌کند.

## فایل‌های اصلی

- `app/Dashboard/DashboardConfigLoader.php`
- `app/Dashboard/DashboardEngine.php`
- `app/Dashboard/LayoutEngine.php`
- `app/Dashboard/PageEngine.php`
- `app/Dashboard/WidgetEngine.php`
- `app/Dashboard/DashboardTheme.php`
- `config/dashboard/products/restaurant-management.json` و `config/dashboard/products/salon-management.json`
- `assets/css/dashboard-engine.css`
- `assets/js/dashboard-engine.js`

## مرزهای امنیتی

مخفی شدن Navigation جایگزین کنترل دسترسی نیست. Controller و Data Provider واقعی باید مجدداً TenantContext، Permission و Entitlement را بررسی کنند. Endpoint Manifest نیز فقط برای محصولی پاسخ می‌دهد که Tenant به آن دسترسی دارد و اشتراک فعال دارد. پیکربندی هیچ SQL، PHP، کلاس، callback، URL خارجی یا HTML اجرایی نمی‌پذیرد.

## موارد باقی‌مانده برای پذیرش کامل فاز

1. اتصال Manifest به رندر واقعی Sidebar و Page در پنل؛ در حال حاضر Shell قدیمی همچنان Navigation ثابت خود را نمایش می‌دهد.
2. ثبت و پیاده‌سازی Providerهای واقعی Widgetها برای هر محصول، با Queryهای Tenant/Branch-scoped و تست منفی.
3. اتصال مسیرهای Manifest به Routeهای واقعی و موجود؛ Manifest به‌تنهایی Route یا Controller ایجاد نمی‌کند.
4. تست مرورگر در محیط اجرایی PHP/MySQL برای RTL، Responsive، Loading، Empty، Error و Success.
5. اجرای موفق Workflowهای PHP lint و تست واحد Dashboard Engine و رفع هر خطای احتمالی پیش از پذیرش.

## تست

تست واحد مستقل: `php tests/Unit/DashboardEngineTest.php`

Workflow `.github/workflows/php-lint.yml` برای Branchهای فاز ۲ فعال است. در اجرای موفق GitHub Actions با شناسه `46981238757`، PHP 8.1 lint، تست SaaS Core، تست واحد Dashboard Engine، Migrationها و Integration Testهای MySQL 8.0 و MariaDB 10.11 و اعتبارسنجی نصب تازه همگی موفق شدند. تست مرورگر و ادغام رندر UI هنوز انجام نشده است.
