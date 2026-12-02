# گزارش خروج فاز سه منوچی — Industry Registry و Module Architecture

- تاریخ: 2026-12-02
- شاخه: `phase-3/industry-modules`
- Pull Request: [#3](https://github.com/amir-jafari888/digital-menu/pull/3)
- وضعیت PR: باز و Draft؛ Merge نشده است.
- وضعیت فاز دو: طبق تصمیم مالک محصول، موقتاً Skip و خارج از دامنه این فاز است.

## ۱. نتیجه اجرایی

زیرساخت ثبت صنف‌ها، محصولات و ماژول‌ها، نسخه‌بندی Manifest، حل وابستگی‌ها، اعتبارسنجی ترکیب Product، کنترل دسترسی Backend و تنظیمات Tenant/Branch پیاده‌سازی شده است. معماری در همان Modular Monolith فعلی باقی مانده و Manifestها صرفاً metadata هستند؛ هیچ PHP یا کد اجرایی از Manifest بارگذاری یا اجرا نمی‌شود.

فاز سه از نظر پیاده‌سازی زیرساختی آماده بازبینی مالک محصول است؛ این گزارش به معنی انتشار ۲۱ SaaS عملیاتی یا آماده‌بودن Production نیست.

## ۲. دامنه صنفی

- ۲۱ صنف برنامه‌ریزی‌شده به‌علاوه صنف عمومی `other` در Registry موجودند.
- ۲۲ رکورد Product متناظر در داده پایه تعریف شده‌اند.
- ۶۳ Industry Capability با وضعیت اولیه `planned` ثبت شده‌اند.
- هیچ Capability صرفاً به دلیل وجود در ماتریس، به‌عنوان قابلیت آماده و قابل فروش منتشر نشده است.
- ساخت ماژول‌های عملیاتی واقعی، صفحات، گردش‌کارها و مدل‌های دامنه هر صنف به فاز چهار تعلق دارد؛ تعیین required/recommended/optional برای تمام صنف‌ها بدون تأیید محصولی حدس زده نشده است.

## ۳. قابلیت‌های پیاده‌سازی‌شده

### Registry و Manifest
- ثبت و مدیریت Industry و SaaS Product با وضعیت‌های development/testing/published/disabled.
- ثبت ماژول‌های shared و industry با Manifest دارای schema version.
- اعتبارسنجی فیلدهای Manifest، شناسه‌ها، permissionها، entitlementها، route/page/widget/event referenceها، capabilityها، metadata داده و settings schema.
- رد کلیدهای ناشناخته و هرگونه تلاش برای قراردادن handler یا مسیر اجرای کد در Manifest.

### Versioning و Dependency
- ذخیره snapshot immutable هر نسخه همراه Core constraint، checksum و status.
- جلوگیری از تغییر Manifest بدون افزایش نسخه و جلوگیری از عقب‌گرد نسخه.
- پشتیبانی از constraintهای محدود و مشخص: `*`، نسخه دقیق، `^`، `~` و `>=`.
- حل dependencyهای required به‌صورت transitive؛ optional خودکار فعال نمی‌شود و conflicts ترکیب ناسازگار ایجاد می‌کند.
- جلوگیری از انتشار ماژولی که dependency اجباری منتشرنشده، constraint ناسازگار، Core ناسازگار یا چرخه dependency داشته باشد.

### Industry/Product Composition
- تعریف ماژول‌های required/recommended/optional برای هر صنف.
- پشتیبانی از فعال‌سازی پیش‌فرض و override در سطح Product.
- اعتبارسنجی سازگاری Industry، Product، Module، نسخه‌ها و dependencyها پیش از انتشار.
- جلوگیری از تغییر ترکیب منتشرشده به وضعیت نامعتبر.

### Backend Access و تنظیمات
- الزام Product context، عضویت Tenant و اشتراک فعال همان Product برای دسترسی به Module.
- ارزیابی entitlementهای ماژول درخواستی و dependencyهای required آن؛ ماژول اختیاری نامرتبط دسترسی سایر ماژول‌ها را مسدود نمی‌کند.
- enforce کردن entitlement متصل به Industry Capability.
- بررسی Permission اعلام‌شده توسط خود ماژول و سپس نقش کاربر در AuthorizationService.
- تنظیمات Product → Tenant → Branch با schema validation، versioning و audit؛ بدون نشت داده میان Tenantها.
- APIهای Tenant برای خواندن و ذخیره تنظیمات با Product ID صریح، بررسی عضویت/Branch scope، CSRF و `settings.manage`.

### API مدیریت پلتفرم
- فهرست و مدیریت Industryها، Productها و Moduleها.
- مشاهده تاریخچه نسخه و checksum ماژول.
- ثبت Manifest، اتصال/جداسازی ماژول، تعیین requirement صنفی، مدیریت Capability و entitlement، اعتبارسنجی composition و تغییر وضعیت Registry.
- تمام مسیرهای مدیریتی با Super Admin و مسیرهای نوشتنی با CSRF محافظت شده‌اند.

## ۴. دیتابیس و Migration

- Migration افزایشی `002_industry_modules.sql` اضافه شده است.
- جدول‌های version، dependency، industry module، capability، module capability، module permission، module entitlement و tenant module settings ایجاد می‌شوند.
- `database.sql` به‌عنوان schema کامل canonical به‌روزرسانی شده است.
- Migration runner به‌صورت پیش‌فرض Dry Run است؛ اجرای واقعی نیازمند flagهای صریح، تأیید Backup و در Production یک flag جداگانه است.
- قفل اجرای هم‌زمان Migration و tracking اجراها اضافه شده است.
- اجرای Migration روی دیتابیس واقعی یا Production انجام نشده است.

## ۵. شواهد تست

Workflow در GitHub Actions شامل این موارد است:
- PHP 8.1 syntax lint و SaaS Core policy smoke tests.
- اجرای Migration و backfill روی MySQL 8 و MariaDB 10.11.
- اجرای مجدد Migration برای بررسی resumability.
- Integration tests مربوط به SaaS Core و Industry Modules.
- نصب دوباره canonical `database.sql` برای بررسی fresh install.

در آخرین اجرای مشاهده‌شده، سه Job مربوط به PHP lint، MySQL 8 و MariaDB 10.11 موفق گزارش شده‌اند؛ وضعیت نهایی Workflow در لحظه تهیه این گزارش هنوز در حال نهایی‌شدن بود. نتیجه نهایی همان Run باید پیش از تبدیل PR به Ready-for-review دوباره بررسی شود.

## ۶. موارد عمداً خارج از این فاز

1. Dashboard Engine و اتصال واقعی Navigation/Page/Widget؛ فاز دو Skip است.
2. پیاده‌سازی گردش‌کار و صفحات عملیاتی ۲۱ محصول؛ فاز چهار.
3. فروش، پرداخت واقعی، Provisioning و SSO؛ فاز پنج.
4. browser E2E، بازبینی امنیتی مستقل، Backup/Restore و آماده‌سازی Production؛ فاز شش.
5. انتخاب محصولات پایلوت و تأیید نهایی required/recommended/optional برای هر صنف.
6. سیاست داده حساس Clinic و Veterinary، retention و دسترسی اضطراری.
7. مرزبندی نهایی Customer/Patient/Student/Guest و قواعد مالی تخصصی.

## ۷. وضعیت تحویل

- پیاده‌سازی در PR #3 قرار دارد و Merge نشده است.
- فاز دو دست‌نخورده و Skip باقی مانده است.
- هیچ Migration روی دیتابیس واقعی اجرا نشده است.
- بازبینی مالک محصول و تأیید تصمیم‌های تجاری باقی مانده‌اند.
- برای ورود به فاز چهار، ابتدا باید Dashboard Engine فاز دو اجرا شود یا دامنه صفحات محصولی با تصمیم صریح جدید بازتعریف شود.
