# مرحله ۲ رودمپ داشبورد — Forms Engine

## تصمیم‌های محصولی ثبت‌شده (2026-12-04)

- قرارداد فرم‌ها از ابتدا schema-driven است؛ تعریف فرم از کد اجرایی جداست.
- فیلدهای سفارشی و شرطی در قرارداد پشتیبانی می‌شوند، اما فقط تعریف‌های ثبت‌شده توسط Backend قابل اجرا هستند.
- فرم‌های چندمرحله‌ای و گروه‌های تکرارشونده پشتیبانی می‌شوند؛ فعال‌سازی آن‌ها به نیاز واقعی جریان هر صنف وابسته است.
- قرارداد قابلیت Draft را دارد، اما ذخیره/بازیابی Draft فقط پس از تعیین طبقه‌بندی داده، سیاست نگهداری و رمزنگاری payload فعال می‌شود.
- اعتبارسنجی سمت سرور مرجع نهایی است.
- فایل‌ها در این قرارداد عمومی پذیرفته نمی‌شوند؛ آپلود باید از Secure Document Engine عبور کند.

## پیاده‌سازی این برش

- `DashboardFormDefinition`: قرارداد immutable و data-only برای فرم، فیلدها، مرحله‌ها و گروه‌های تکرارشونده.
- `DashboardFormValidator`: اعتبارسنجی اجباری/اختیاری، نوع، طول، عدد، تاریخ، ایمیل، گزینه‌های select، شرط نمایش و گروه‌های تکرارشونده.
- `DashboardFormRegistry`: ثبت و resolve فرم فقط از کد مورد اعتماد سرور؛ درخواست و Manifest قادر به معرفی کلاس یا callback نیستند.
- `DashboardFormActionHandlerInterface` و `DashboardFormActionRegistry`: قرارداد adapterهای CRUD دامنه‌ای؛ هر فرم فقط به handler صریح همان Product/Form متصل می‌شود.
- `DashboardFormActionService`: کنترل ProductAccess، Branch انتخاب‌شده، Permission و اعتبارسنجی سمت سرور پیش از dispatch عملیات create/update/delete.
- تعریف فرم اکنون فقط کلیدهای شناخته‌شده را می‌پذیرد؛ property ناشناخته در سطح فرم، مرحله، فیلد، شرط نمایش و گزینه select رد می‌شود.
- محدودیت‌های عددی فقط برای فیلد عددی و محدودیت طول فقط برای فیلدهای متنی مجاز است؛ تنظیمات ناسازگار با نوع فیلد رد می‌شوند.
- در فرم چندمرحله‌ای هر فیلد سطح اول باید به یک مرحله مشخص متصل باشد.
- اعتبارسنجی یک مرحله، مقادیر مراحل قبلی را فقط به‌عنوان context شرط‌ها می‌پذیرد و ارسال هر فیلد از مراحل بعدی را رد می‌کند؛ داده مراحل بعدی دیگر بی‌صدا نادیده گرفته نمی‌شود.
- تست واحد مستقل برای مسیرهای معتبر و نامعتبر.

## مرزهای عمدی

این مرحله داده فرم را مستقیماً داخل جدول‌های عملیاتی ذخیره نمی‌کند. چنین کاری بدون adapter دامنه‌ای می‌تواند یک مخزن موازی و ناسازگار با مدل داده هر صنف بسازد. Mutation نهایی باید به Service تخصصی هر جریان متصل شود و permission/entitlement/tenant/product/branch را همان‌جا دوباره بررسی کند.

هیچ Draftی به‌صورت JSON خام ذخیره نمی‌شود. زیرساخت رمزنگاری‌شده و دارای TTL در بخش بعد مستند شده است و فقط برای فرم‌هایی که صریحاً `supports_drafts=true` دارند فعال می‌شود.

## تست

`php tests/Unit/DashboardFormEngineTest.php`

تست XAMPP و مرورگر در محیط محلی مالک پروژه انجام‌پذیر است و از راه دور ادعای اجرای آن نمی‌شود.

## اتصال عملیاتی و پیش‌نویس رمزنگاری‌شده

- API دریافت Schema: `GET /api/index.php/tenant/products/{productId}/forms?branch_id={branchId}`.
- API اعتبارسنجی: `POST /api/index.php/tenant/products/{productId}/forms/{formId}/validate`؛ اعتبارسنجی سرور مرجع نهایی است و از مرحله فعلی پشتیبانی می‌کند.
- API ایجاد رکورد: `POST /api/index.php/tenant/products/{productId}/forms/{formId}/records`.
- API ویرایش: `PUT /api/index.php/tenant/products/{productId}/forms/{formId}/records/{recordId}`.
- API حذف نرم: `DELETE /api/index.php/tenant/products/{productId}/forms/{formId}/records/{recordId}`؛ پاسخ صریحاً `archived=true` می‌دهد.
- اولین فرم متصل به عملیات واقعی: ایجاد هنرجو در محصول آموزش؛ از `EducationService::createStudent` استفاده می‌کند و permission در لایه فرم و سرویس دامنه دوباره بررسی می‌شود.
- Update هنرجو از `EducationService::updateStudent` و حذف نرم از `EducationService::archiveStudent` عبور می‌کند؛ حذف فیزیکی انجام نمی‌شود تا ثبت‌نام‌ها و سوابق تاریخی حفظ شوند. هر دو عملیات Tenant/Product/Branch و permission را در Domain Service enforce می‌کنند.
- پیش‌نویس‌ها در جدول جداگانه و با AES-256-GCM رمز می‌شوند؛ AAD شامل Tenant، Product، Branch، User، Form، Draft ID و نسخه Schema است. نسخه Schema بخشی از تعریف immutable فرم است و هنگام بازیابی با نسخه ذخیره‌شده تطبیق داده می‌شود؛ بازیابی/ویرایش/حذف فقط در scope مالک ممکن است.
- API پیش‌نویس: `POST .../forms/{formId}/drafts`، `GET .../forms/{formId}/drafts/{draftId}` و `DELETE .../forms/{formId}/drafts/{draftId}`.
- Migration جدید: `032_dashboard_form_drafts.sql`. پاکسازی منقضی‌ها از طریق `DashboardFormDraftService::purgeExpired()` انجام می‌شود؛ زمان انقضا در هر ذخیره/به‌روزرسانی تمدید می‌شود.
- برای فعال‌سازی Draft باید `APP_KEY` واقعی و حداقل ۳۲ کاراکتری و `DASHBOARD_FORM_DRAFT_TTL_SECONDS` در بازه ۳۰۰ تا ۲۵۹۲۰۰۰ ثانیه تنظیم شده باشد. برای چرخش کلید بدون از دست‌دادن Draftهای زنده، از `DASHBOARD_FORM_DRAFT_KEYRING_JSON` (نگاشت key-id به secretهای مستقل ۳۲+ کاراکتری) و `DASHBOARD_FORM_DRAFT_ACTIVE_KEY_ID` استفاده می‌شود؛ کلید فعال برای ذخیره‌های جدید و کلیدهای قبلی برای بازیابی داده‌های موجود استفاده می‌شوند. در مهاجرت از حالت legacy، مقدار فعلی `APP_KEY` را با شناسه `legacy` در keyring نگه دار و کلید جدید را با شناسه جداگانه فعال کن؛ حذف یا جایگزینی `legacy` پیش از صفرشدن Draftهای وابسته باعث از دست‌رفتن قابلیت بازیابی آن‌ها می‌شود. اگر keyring یا TTL ناقص باشد، سرویس fail-closed است.
- فرم‌های کاتالوگ فعلی Draft را فعال نکرده‌اند؛ بنابراین زیرساخت آماده است اما هیچ داده‌ای بدون opt-in صریح فرم ذخیره نمی‌شود.

- پاکسازی زمان‌بندی‌شده: دستور CLI `php bin/dashboard-form-drafts-prune.php 500` حداکثر ۵۰۰ پیش‌نویس منقضی را در هر اجرا حذف می‌کند؛ پیشنهاد عملیاتی اجرای ساعتی آن از Cron/Task Scheduler است. انقضا در زمان خواندن هم enforce می‌شود و وابسته به اجرای پاکسازی نیست.
- دستور `php bin/dashboard-form-drafts-key-usage.php` تعداد Draftهای وابسته به هر key-id را نشان می‌دهد. کلید قدیمی را فقط پس از صفرشدن شمارنده آن (با پایان TTL/پاکسازی یا بازنویسی Draft) از keyring حذف کنید. تغییر مستقیم `APP_KEY` در حالت legacy بدون مهاجرت به keyring همچنان می‌تواند Draftهای قدیمی را غیرقابل‌بازیابی کند.

- اعتبارسنجی Draft با همان قواعد نوع، قالب، allowlist و محدودیت‌های فیلد انجام می‌شود؛ فقط الزامی‌بودن فیلدهای تکمیل‌نشده و حداقل تعداد گروه برای Draft ناقص موقتاً اعمال نمی‌شود.
- چرخش کلید رمزنگاری با شناسه ذخیره‌شده در ستون `key_id` و Migration `033_dashboard_form_draft_key_rotation.sql` پشتیبانی می‌شود. هنگام بازنویسی یک Draft با کلید فعال رمزنگاری مجدد انجام می‌شود.
- Create، Update و Archive هنرجو از Domain Service واقعی عبور می‌کنند؛ هر سه تغییر همراه با Audit Event در یک تراکنش ثبت می‌شوند.
- دستور عملیاتی شمارش وابستگی کلیدها: `php bin/dashboard-form-drafts-key-usage.php`.

## معیار تکمیل مرحله دوم

هسته Forms Engine در این برش تکمیل شده است:

- [x] قرارداد immutable و نسخه‌دار، ثبت فرم و نگاشت امن Action Handler
- [x] اعتبارسنجی سمت سرور و تست منفی برای فیلدها، شرط‌ها، مراحل و گروه‌ها
- [x] APIهای Schema، Validate، Create، Update و Soft Delete
- [x] کنترل Tenant/Product/Branch، Permission، Entitlement، نشست و CSRF در مسیرهای عملیاتی
- [x] Draft رمزنگاری‌شده با TTL، مالکیت، schema version، key rotation و پاکسازی
- [x] اتصال end-to-end یک فرم واقعی به Domain Service آموزش، همراه با Audit و تست جداسازی شعبه
- [x] تست واحد و Integration در CI برای MySQL 8 و MariaDB 10.11
- [x] مستندات قرارداد، API، نگهداری Draft و چرخش کلید

این تکمیل به معنی تولید فرم نمایشی برای تمام ۲۱ محصول نیست. هر فرم صنفی جدید باید هم‌زمان با وجود عملیات معتبر در Domain Service همان محصول ثبت شود؛ افزودن فرم بدون جریان دامنه‌ای واقعی، عمداً خارج از معیار پذیرش این مرحله است. Renderer، Stepper و تجربه نهایی مرورگر در فاز UI رودمپ قرار دارند و به این مرحله تعلق ندارند.
