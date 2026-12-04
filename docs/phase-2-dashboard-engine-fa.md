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
- **Forms Engine API (partial):** کاتالوگ سروری، دریافت Schema، اعتبارسنجی و ایجاد هنرجو در محصول Education به Domain Service واقعی متصل شده‌اند؛ Draft رمزنگاری‌شده نیز API و CLI نگهداری دارد، اما تا opt-in فرم فعال نیست. فرم‌های سایر محصولات و update/delete دامنه‌ای هنوز به adapter واقعی نیاز دارند.
- **Authenticated Admin Rendering (partial):** داشبورد اصلی کاربران Tenant برای محصولات غیر legacy از `ProductAccessService`، `TenantContext`، Manifest مجازشده و `DashboardPageService` استفاده می‌کند؛ محصول generic قدیمی `menuchi-core` روی داشبورد سازگاری قبلی باقی می‌ماند.
- **Operational Widget Providers:** Restaurant و Salon Providerهای تخصصی سفارش/نوبت دارند. برای ۱۹ محصول دیگر نیز Provider مشترک و whitelist‌شده برای شمارش ثبت‌های امروز، روند هفت‌روزه و جدول رکوردها اضافه شده است؛ همه Queryها دقیقاً Tenant + Product + Branch را فیلتر می‌کنند و فقط شناسه، وضعیت و زمان را می‌خوانند. Provider مالی و Activity همچنان تا تصویب قرارداد مالی و اتصال منبع رخداد، صریحاً unavailable برمی‌گردانند.
- **Navigation Safety:** هر آیتم Sidebar فقط وقتی نمایش داده می‌شود که `id` آن به یک Page مجاز در همان Manifest وصل باشد؛ لینک‌ها از Route مشترک `/dashboard/{pageId}` عبور می‌کنند و به Controllerهای legacy با scope گسترده متصل نمی‌شوند. انتخابگر شعبه فقط شعبه‌های فعال مجاز برای Membership را نشان می‌دهد؛ `branch_id` بین صفحات حفظ و در هر درخواست دوباره اعتبارسنجی می‌شود.
- **Widget State Contract:** Provider می‌تواند وضعیت `empty` یا `unavailable` را همراه پیام امن برگرداند؛ خطای داخلی Provider به Tenant افشا نمی‌شود.
- **Manifest Coverage:** برای هر ۲۱ محصول Manifest مستقل با permission، entitlement، Navigation، Overview و صفحه دامنه‌ای اولیه ثبت شده است. ۱۹ محصول غیر از Restaurant/Salon اکنون Provider خواندنی عمومی دارند؛ این پوشش به معنی تکمیل عملیات تخصصی یا CRUD نیست.
- **Sensitive Industry Boundary:** Manifest کلینیک و دامپزشکی فقط صفحه نوبت اداری دارد؛ هیچ Widget یا Preview شامل پرونده پزشکی، تشخیص یا داده درمانی نیست.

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

1. تکمیل UI رندر فرم و Stepper در فاز ۷؛ API پایه Schema/Validate/Create برای فرم Education موجود است، اما فرم‌های دیگر تا زمان اتصال به Domain Service معتبر اضافه نمی‌شوند؛ فرم Education اکنون create/update و archive نرم دارد.
2. تکمیل Providerهای تخصصی هر صنف، Activity stream و قرارداد KPIهای مالی؛ Providerهای عمومی ۱۹ محصول اکنون فقط رکوردهای پایه را می‌خوانند و جایگزین گزارش‌های تخصصی یا عملیات CRUD نیستند.
3. تکمیل فرم‌ها، عملیات CRUD و Workflowهای تخصصی هر محصول؛ Providerهای عمومی فعلی فقط آمار پایه، روند ثبت و جدول read-only ارائه می‌کنند.
4. تست مرورگر در محیط اجرایی PHP/MySQL برای RTL، Responsive، Loading، Empty، Error و Success و بررسی تعاملی Branch selector.
5. اجرای موفق کامل Workflowهای PHP lint و Integration روی MySQL/MariaDB و رفع خطاهای احتمالی پیش از پذیرش.

## تست

تست واحد مستقل: `php tests/Unit/DashboardEngineTest.php`

Workflow `.github/workflows/php-lint.yml` برای Branchهای فاز ۲ فعال است. در اجرای موفق GitHub Actions با شناسه `46981238757`، PHP 8.1 lint، تست SaaS Core، تست واحد Dashboard Engine، Migrationها و Integration Testهای MySQL 8.0 و MariaDB 10.11 و اعتبارسنجی نصب تازه همگی موفق شدند. تست مرورگر و ادغام رندر UI هنوز انجام نشده است.
