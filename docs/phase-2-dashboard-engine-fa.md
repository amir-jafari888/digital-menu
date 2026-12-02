# فاز ۲ — Dashboard Engine

## وضعیت پیاده‌سازی

این تغییر، زیرساخت اولیه و قابل توسعه Dashboard Engine را روی معماری PHP فعلی اضافه می‌کند. تنظیمات داشبورد داده‌ی JSON نسخه‌دار هستند؛ هیچ کد، Query یا نام کلاس از تنظیمات اجرا نمی‌شود.

## اجزا

- **Configuration Contract:** نسخه Schema، شناسه محصول، نام، Layout، Theme، Navigation و Pages/Widgets اعتبارسنجی می‌شوند. شناسه‌ها یکتا هستند، Route فقط مسیر داخلی مجاز است و اندازه فایل محدود است.
- **Layout Contract:** هر محصول Layout مستقل خود را اعلام می‌کند؛ Shell مشترک برنامه همچنان مسئول Header/Sidebar و Responsive behavior است. مقادیر Layout داده‌اند و به‌عنوان HTML اجرا نمی‌شوند.
- **Navigation:** منو از Manifest خوانده می‌شود و پیش از ارائه، مجوز و Entitlement سمت Backend بررسی می‌شود. این فیلتر صرفاً UX است و جایگزین Guard مسیرهای واقعی در Controller نیست.
- **Page Contract:** صفحات به مسیرهای داخلی متصل می‌شوند؛ اجرای Handler از طریق JSON مجاز نیست. اتصال Route به Controller باید در Router ثبت صریح داشته باشد.
- **Widget Contract:** فقط چهار نوع محدود stat/chart/activity/table پذیرفته می‌شوند. Manifest اجازه تعریف SQL یا Data Provider دلخواه نمی‌دهد؛ هر Widget باید Provider واقعی و مجاز سمت سرور داشته باشد.
- **Theme:** توکن‌های رنگ Hex به CSS variables تبدیل می‌شوند. هیچ CSS دلخواه یا URL وارد CSS نمی‌شود.
- **API Integration:** پاسخ Resolve یک قرارداد داخلی است؛ فراخوانی API و اعتبارسنجی Response در کلاینت باید از API موجود عبور کند و خطاهای 401/403/419 را به‌صورت صریح مدیریت کند.

## نمونه‌های آزمایشی

- `restaurant.json`: رستوران با سفارش، منو، مشتری و انبار.
- `salon.json`: سالن زیبایی با نوبت، مشتری، پرسنل و منابع.

هر دو از یک Engine و یک Schema استفاده می‌کنند و فقط Manifest متفاوت دارند.

## مرز امنیتی مهم

مخفی شدن یک آیتم Navigation به معنی مجاز شدن یا ممنوع شدن عملیات نیست. هر Route/Controller و هر Data Provider باید مجدداً TenantContext، Permission و Entitlement را بررسی کند. Dashboard Engine به‌تنهایی مجوز دسترسی به داده ایجاد نمی‌کند.

## کارهای لازم برای ادغام نهایی

- ثبت Routeهای واقعی هر ماژول در Router؛ Manifest به‌تنهایی Route جدید ایجاد نمی‌کند.
- پیاده‌سازی Data Providerهای اختصاصی و تست Tenant Scope برای هر Widget.
- اتصال صفحه‌های تخصصی موجود به Page Contract بدون تبدیل آن‌ها به JSON.
- تست Browser واقعی در محیط دارای PHP/MySQL و بررسی RTL/Responsive.

## اجرای تست‌ها

تست‌های این تغییر با PHPUnit نوشته نشده‌اند، چون پروژه در حال حاضر وابستگی Composer اجباری ندارد. تست واحد مستقل در `tests/Unit/DashboardEngineTest.php` با PHP CLI اجرا می‌شود. تست‌های دیتابیس/Browser باید در محیط توسعه پروژه اجرا شوند.
