# مرحله ۱ رودمپ داشبورد — Data Provider Engine

> وضعیت: پیاده‌سازی اولیه روی شاخه مستقل؛ پذیرش نهایی منوط به CI و تست واقعی محیط MySQL/XAMPP است.
> منطقه زمانی داشبورد: `Asia/Tehran`
> محدوده داده: فقط Tenant، Product و Branch انتخاب‌شده

## تصمیم‌های محصول تثبیت‌شده

1. داشبورد فقط داده شعبه انتخاب‌شده را نمایش می‌دهد. تغییر شعبه یعنی resolve مجدد Context و دریافت داده همان شعبه؛ هیچ تجمیع ضمنی چندشعبه‌ای مجاز نیست.
2. timezone محاسبات داشبورد `Asia/Tehran` است.
3. داده‌های تاریخی `DATETIME` بدون timezone به UTC تبدیل نمی‌شوند. مهاجرت زمانی نیازمند طرح مستقل، backfill و rollback است.

## اجزای اضافه‌شده

- `DashboardDataProviderInterface`: قرارداد مشترک Provider.
- `DashboardDataQuery`: اعتبارسنجی تاریخ، صفحه، اندازه صفحه، sort و فیلترهای allow-list شده.
- `DashboardDataResult`: envelope یکپارچه با stateهای `ready`، `empty`، `unavailable` و `error`.
- `DashboardDateRange`: ساخت مرزهای زمانی محلی و نیمه‌باز `[start,end)` در timezone تهران.
- `DashboardDataProviderRegistry`: ثبت و resolve کردن Providerهای server-side؛ Manifest امکان معرفی کلاس یا SQL ندارد.
- `DashboardOperationalRecordProvider`: Provider تخصصی فهرست سفارش رستوران و نوبت سالن.
- `DashboardRecordDataProvider`: Provider عمومی read-only برای ۱۹ محصول دیگر.
- اتصال جدول‌های رکورد داشبورد به قرارداد جدید از مسیر `DashboardPageService`.

## قواعد Query و امنیت

- هر Query به `tenant_id`، `product_id` و `branch_id` دقیق محدود است.
- نبود Tenant/Product معتبر خطای دامنه است؛ نبود شعبه انتخاب‌شده با state برابر `unavailable` بسته می‌شود و `branch_id=0` هرگز به معنی «همه شعب» تفسیر نمی‌شود.
- تطابق slug محصول درخواست‌شده با Product داخل Context بررسی می‌شود.
- نام جدول، ستون، expression و sort فقط از whitelist کد سمت سرور می‌آیند.
- مقدارهای فیلتر با پارامتر bind می‌شوند.
- صفحه از ۱ شروع می‌شود؛ `per_page` بین ۱ تا ۱۰۰ و پیش‌فرض ۲۰ است.
- فیلتر تاریخ باید هر دو مقدار `from` و `to` را داشته باشد؛ تاریخ نامعتبر و بازه معکوس رد می‌شود.
- جدول‌های رکورد در نبود فیلتر تاریخ، رفتار تاریخی خود را حفظ می‌کنند؛ فیلتر تاریخ اختیاری است.
- فیلدهای شخصی و مالی در Provider عمومی انتخاب نمی‌شوند.

## زمان

- `DashboardDateRange::day()` و `trailingDays()` مرزهای تاریخ را با timezone صریح تهران تولید می‌کنند.
- مرز پایان انحصاری است؛ روز کامل با `>= start AND < end` خوانده می‌شود.
- Widgetهای آماری و روند موجود نیز به مرزهای پارامتری تهران منتقل شده‌اند و دیگر به `CURDATE()` سرور دیتابیس وابسته نیستند.
- زمان ذخیره‌شده در schema فعلی همچنان DATETIME محلی است؛ این مرحله migration یا تبدیل UTC انجام نمی‌دهد.

## مواردی که عمداً در این مرحله فعال نشده‌اند

- KPI مالی، فروش، پرداخت، refund و settlement تا تصویب قرارداد مالی همچنان unavailable هستند.
- Activity Stream هنوز منبع رویداد یکپارچه ندارد و unavailable باقی می‌ماند.
- داده درمانی/پرونده بالینی برای Clinic و Veterinary اضافه نشده است.
- Providerهای عمومی ۱۹ صنف فقط داده‌های whitelisted موجود را می‌خوانند؛ این به معنی تکمیل Workflow یا قابلیت عملیاتی همه صنف‌ها نیست.
- UI فیلترهای تعاملی تاریخ، صفحه‌بندی و sort در مرحله رابط کاربری تکمیل می‌شود؛ قرارداد Backend در این مرحله آماده است.

## تست‌های اضافه‌شده

- `tests/Unit/DashboardDataContractTest.php`
- `tests/Unit/DashboardDataProviderRegistryTest.php`
- Workflow مربوط به PHP lint برای اجرای این دو تست به‌روزرسانی شده است.

## معیار پذیرش باقیمانده

- CI باید روی PHP 8.1 موفق شود.
- Integration واقعی با MySQL 8 و MariaDB 10.11 باید موفق شود.
- تست منفی واقعی برای دو Tenant، دو Product و دو Branch باید در مسیر Integration اثبات کند که هیچ داده‌ای نشت نمی‌کند.
- اجرای XAMPP و تست مرورگر محلی توسط مالک پروژه انجام می‌شود؛ از راه دور ادعای اجرای آن نمی‌شود.
