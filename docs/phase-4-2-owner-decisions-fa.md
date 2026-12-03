# تصمیم‌های باز و دروازه‌های مالک/محیط — مرحله 4.2

این سند فهرست جدید کار نیست؛ ثبت رسمی همان موانعی است که در دفتر ثابت خروج مرحله 4.2 از ابتدا جدا شده‌اند. هیچ‌یک از موارد زیر مجوزی برای گسترش محدوده 4.2 نیست.

## ADR-4.2-001 — نگاشت CRM به سفارش‌های legacy
**وضعیت:** Owner Decision Required

جدول‌های legacy سفارش و منو product_id ندارند و منوها در سطح tenant تعریف شده‌اند. در tenant چندمحصولی، اتصال خودکار سفارش به CRM یک محصول می‌تواند داده را بین محصولات مخلوط کند. پیش از اتصال باید منبع حقیقت رابطه Menu → Product تعیین شود. تا آن زمان هیچ تطبیق بر اساس تلفن، tenant یا حدس انجام نمی‌شود.

## ADR-4.2-002 — Support aggregate
**وضعیت:** Owner Decision Required

در کد فعلی جدول/سرویس/aggregate پشتیبانی وجود ندارد. اتصال CRM به Support بدون تعریف مدل تیکت، مالکیت، وضعیت‌ها و سطح دسترسی، به معنی ساخت محصول جدید و خروج از محدوده است. ابتدا باید تصمیم گرفته شود Support در کدام محصول/فاز و با چه قرارداد داده‌ای ساخته می‌شود.

## ADR-4.2-003 — Resource برای کلاس‌های آموزش
**وضعیت:** Owner Decision Required

کلاس آموزشی زمان و ظرفیت دارد اما شناسه اتاق/فضا یا سیاست استفاده از Resource ندارد. اتصال خودکار کلاس به اتاق یا Resource فرضی، قرارداد عملیاتی می‌سازد که هنوز تأیید نشده است.

## ADR-4.2-004 — تولید گل‌فروشی
**وضعیت:** Owner Decision Required

رکورد سفارش گل‌فروشی quantity یا واحد خروجی معتبر و recipe/material mapping ندارد. quantity و مصرف مواد از روی occasion یا متن سفارش قابل استنتاج نیست. اتصال Production تا تعیین قرارداد تعداد/واحد و BOM متوقف است.

## ADR-4.2-005 — مصرف مواد خشکشویی
**وضعیت:** Owner Decision Required

item_count تعداد اقلام/لباس است، نه میزان قطعی ماده شوینده. مصرف به نوع خدمت، جنس/وزن و recipe وابسته است. تا تعیین واحد و recipe مصرف، هیچ ضریب مصرفی حدس زده نمی‌شود.

## ADR-4.2-006 — سیاست مالی و کمیسیون
**وضعیت:** Owner Decision Required

currency، tax، rounding، refund، ledger، reconciliation و مبنای commission نیازمند قرارداد مالی صریح هستند. مقدار پیش‌فرض یا منطق محاسباتی از سمت پیاده‌سازی ساخته نمی‌شود.

## ADR-4.2-007 — سیاست رزرو و تقویم
**وضعیت:** Owner Decision Required

cancellation window، penalty، prepayment، timezone، DST، overnight و قواعد تقویم باید به‌صورت policy مستقل تعیین شوند. وضعیت‌های فعلی shared Booking فقط چرخه فنی رزرو را پوشش می‌دهند، نه سیاست تجاری تأییدنشده را.

## ADR-4.2-008 — هویت و ادغام CRM
**وضعیت:** Owner Decision Required

duplicate detection، merge و cross-product identity نیازمند تصمیم درباره هویت canonical و حفظ audit trail است. تطبیق یا ادغام خودکار انجام نمی‌شود.

## ADR-4.2-009 — نگهداری اسناد و داده حساس
**وضعیت:** Owner Decision Required

retention، purge فیزیکی، legal hold و سیاست اسناد Clinic/Veterinary باید تعیین شوند. اسناد Clinical/Veterinary تا تصویب سیاست داده حساس غیرفعال می‌مانند.

## ADR-4.2-010 — گزارش‌های اختصاصی و timezone
**وضعیت:** Owner Decision Required

KPIهای اختصاصی هر vertical و timezone گزارش باید تعریف شوند. Shared operational summary فعلی فقط شاخص‌های عملیاتی موجود را برمی‌گرداند و financial metrics را عمداً null نگه می‌دارد.

## ADR-4.2-011 — ارسال واقعی Notification
**وضعیت:** Environment Blocked

event routing، consent check، outbox و worker adapter تست شده‌اند؛ ارسال واقعی و receipt نیازمند endpoint و credential معتبر محیط است. هیچ credentialی در repo یا کد hardcode نمی‌شود.

## ADR-4.2-012 — اسکن بدافزار و storage عملیاتی
**وضعیت:** Environment Blocked

HTTP multipart upload/download با storage خصوصی موقت خارج از web root تست شده است. production PRIVATE_STORAGE_PATH و scanner executable در محیط واقعی باید پیکربندی شوند. retention و purge همچنان تابع ADR-4.2-009 است.

## ADR-4.2-013 — اجرای backfill موجودی tenantها
**وضعیت:** Owner/Operator Action Required

API backfill برای Apparel و Pet-shop پیاده‌سازی و تست شده است؛ هر رکورد باید unit صریح داشته باشد و درخواست باید با confirm=true انجام شود. هیچ موجودی tenant واقعی از این PR به‌صورت خودکار وارد ledger نشده است. اجرای backfill روی داده واقعی باید توسط اپراتور همان tenant با unit map معتبر انجام شود.

---

**قاعده:** تصمیم یا تنظیمی که هنوز ارائه نشده، blocker است؛ نه تسک کدنویسی پنهان. هیچ‌یک از این ADRها باعث اضافه‌شدن حوزه نهم به مرحله 4.2 نمی‌شود.
