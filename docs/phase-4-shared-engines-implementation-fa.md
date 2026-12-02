# گزارش پیاده‌سازی Shared Engines — مرحله 4.2

> تاریخ: 2026-12-02  
> شاخه: `phase-4/industry-products`  
> وضعیت: **In Progress — زیرساخت چند Engine پیاده‌سازی شده؛ پذیرش مرحله باز است.**

این گزارش وضعیت واقعی کد را از هدف کامل مرحله جدا می‌کند. وجود migration و endpoint به‌تنهایی به معنی اتصال کامل ۲۱ محصول یا Production readiness نیست.

## فایل‌ها و Migrationها

| Migration | حوزه | اجزای اصلی |
|---|---|---|
| `005_inventory_engine.sql` | Inventory | Warehouse، unit conversion، reservation، supplier، purchase receipt، transfer و idempotency ledger |
| `006_resource_booking_engine.sql` | Resource/Booking | Resource، weekly availability، blackout، booking، allocation و booking event |
| `007_customer_crm_engine.sql` | Customer | Customer profile محصول/شعبه‌محور، preference و consent history |
| `008_staff_workforce_engine.sql` | Workforce | Staff profile، skill، shift، time off و assignment |
| `009_notification_engine.sql` | Notification | Template، outbox، delivery events |
| `010_workflow_reporting_engine.sql` | Workflow/Reporting | Workflow history، domain event outbox و reporting snapshots |
| `011_secure_document_engine.sql` | Document | Private document metadata، version chain و access events |

هر هفت migration در `database.sql` canonical نیز منعکس شده‌اند. canonical SQL همچنان destructive است و نباید روی دیتابیس واقعی import شود.

## 4.2.1 — Inventory & Stock

**پیاده‌سازی‌شده:**
- انبار به تفکیک Tenant/Product/Branch؛ رکوردهای موجود به انبار پیش‌فرض متصل می‌شوند. یک SKU می‌تواند در چند انبار یک شعبه رکورد مستقل داشته باشد و FK مرکب scope انبار را enforce می‌کند.
- هر Inventory Item دارای warehouse و واحد پایه است؛ SKU مستقل برای variantهای کالا قابل استفاده است، اما مدل تخصصی variant پوشاک هنوز ساخته نشده.
- رزرو موجودی با کنترل available quantity، آزادسازی، مصرف اتمیک و expire خودکار رزروهای سررسیدشده.
- جلوگیری از مصرف مستقیم موجودی رزروشده از مسیر movement.
- انتقال بین شعب با draft → shipped → received؛ موجودی در ارسال از مبدأ کم و هنگام دریافت به مقصد افزوده می‌شود.
- Supplier و Purchase Receipt با draft → received/canceled.
- Movementهای purchase، sale، consumption، return، adjustment، waste، purchase_return، transfer_in و transfer_out.
- Idempotency برای رزرو، انتقال و stock movement؛ کلید تکراری با payload متفاوت رد می‌شود.
- تبدیل واحد اختصاصی هر کالا و گزارش reconciliation بین ledger و cached balance.
- APIهای warehouse، reservation، transfer، supplier، purchase receipt، movement، conversion و reconciliation.

**محدودیت باقی‌مانده:**
- Recipe/BOM، تولید، مصرف مواد در سفارش و برگشت کامل فروش end-to-end متصل نشده‌اند.
- valuation و روش بهای تمام‌شده عمداً اجرا نشده؛ وابسته به ADR مالی است.
- مدل Variant تخصصی پوشاک/پت‌شاپ و backfill موجودی verticalهای فعلی باقی است.
- تست هم‌زمانی چند connection واقعی هنوز وجود ندارد؛ قفل ردیف کالا/انبار در کد هست، اما تست رقابتی CI باید اضافه شود.

## 4.2.2 و 4.2.3 — Resource, Availability و Booking

**پیاده‌سازی‌شده:**
- Resource عمومی با type/code/name/capacity/status و branch scope؛ blackout API و منع blackout هم‌پوشان با رزرو فعال.
- availability هفتگی برای Resourceهای scheduled؛ حالت always برای Resourceهای 24/7.
- blackout برای مسدودسازی بازه.
- Booking با lifecycle شامل pending، confirmed، canceled، no_show و completed.
- تخصیص چند Resource به یک Booking.
- کنترل overlap با بازه نیمه‌باز و ظرفیت تجمیعی.
- قفل ردیف Resource قبل از محاسبه ظرفیت برای سریالی‌کردن رزروهای رقیب.
- idempotency key و بررسی تکرار payload.
- اتصال Booking به Customer در همان Product/Branch.
- تاریخچه رویداد Booking و API بررسی availability، ساخت رزرو و transition.

**محدودیت باقی‌مانده:**
- scheduled availability فعلاً برای بازه تک‌روز پیاده شده؛ شیفت شبانه و بازه‌های چندروزه scheduled کامل نیستند.
- timezone استاندارد، UTC persistence، DST، buffer، recurring booking و cancellation policy کامل نیستند.
- مدل‌های رزرو قدیمی Salon/Travel/Hotel/Clinic/Veterinary/Event/Education/Photography هنوز به‌طور کامل migrate نشده‌اند.
- ظرفیت سفر، اتاق هتل و providerهای عمودی هنوز در برخی مسیرها روی فیلدهای متنی/جدول‌های قدیمی‌اند.
- تست هم‌زمانی چند worker/connection هنوز باقی است.

## 4.2.4 — Customer & CRM

**پیاده‌سازی‌شده:**
- پروفایل Customer با scope دقیق Tenant/Product/Branch.
- جست‌وجو، دریافت، archive/active و اتصال Booking.
- consent preference به تفکیک channel و purpose؛ مقدار پیش‌فرض deny.
- ثبت تاریخچه grant/revoke و جلوگیری از تماس بعد از revoke در Notification claim.
- هیچ merge یا identity sharing خودکار بین Productها وجود ندارد.

**محدودیت باقی‌مانده:**
- deduplication، merge، customer tags و تعاملات پشتیبانی/سفارش/فاکتور انجام نشده‌اند.
- workflowهای ۱۷ vertical که نام/تلفن را مستقیم ذخیره می‌کنند به Customer reference منتقل نشده‌اند.
- دسترسی اطلاعات تماس به permissionهای ریزتر نیاز دارد.

## 4.2.5 — Staff & Workforce

**پیاده‌سازی‌شده:**
- Staff profile برای User دارای Membership فعال یا نیروی قراردادی بدون User.
- Branch scope، job title، employment type و status.
- Skill/proficiency.
- Shiftهای هفتگی که به Resource availability متصل می‌شوند.
- Time-off که به Resource blackout تبدیل می‌شود و با رزرو فعال تعارض آن بررسی می‌شود.
- Assignment به Booking/Resource و transition به completed/canceled.

**محدودیت باقی‌مانده:**
- پروفایل چندشعبه‌ای مشترک، dispatch، ظرفیت کاری چندوظیفه‌ای و commission engine کامل نیست.
- فیلدهای متنی assigned_staff/assigned_technician در verticalهای قدیمی هنوز migrate نشده‌اند.
- lifecycleهای اختصاصی منابع انسانی/حقوق و دستمزد خارج از این Engine هستند.

## 4.2.6 — Financial

**عمداً Blocked است.** هیچ Ledger، Payment، Refund، Tax یا Settlement عمومی جدیدی پیاده‌سازی نشده است. تا تعیین ارز، rounding، مالیات، قواعد refund، commission و reconciliation، محاسبات مالی نهایی نباید حدس زده شوند. ADR-004-002 باز می‌ماند.

## 4.2.7 — Notification

**پیاده‌سازی‌شده:**
- Template با channel/purpose/locale.
- Outbox با idempotency، claim اتمیک و SKIP LOCKED، attempts، retry با backoff و dead state.
- رضایت Customer در enqueue و دوباره هنگام claim بررسی می‌شود.
- اگر رضایت revoke شود یا Customer archive شود، اعلان پیش از تحویل dead می‌شود.
- Delivery event و API ساخت Template، enqueue و مشاهده وضعیت.

**محدودیت باقی‌مانده:**
- هیچ Provider یا credentialی پیکربندی نشده و هیچ پیام واقعی ارسال نشده است.
- Adapter/worker اجرایی و delivery receipt واقعی باید بعداً متصل شوند.
- رویدادهای تجاری هر محصول هنوز به Notification outbox متصل نشده‌اند.
- `markSent` فقط پس از تأیید واقعی adapter مجاز است.

## 4.2.8 — Secure Document

**پیاده‌سازی‌شده:**
- metadata سند با Tenant/Product/Branch، subject، version، checksum و access event.
- allow-list واقعی MIME: PDF/JPEG/PNG/plain text و سقف ۲۰ MB.
- نام ذخیره‌سازی تصادفی؛ مسیر فیزیکی در API افشا نمی‌شود.
- دانلود مجدداً authorize می‌شود، SHA-256 بررسی می‌شود و فایل با attachment/nosniff/no-store ارائه می‌شود.
- حذف منطقی و version chain؛ فایل فیزیکی خودکار حذف نمی‌شود.
- مسیر ذخیره‌سازی فقط با `PRIVATE_STORAGE_PATH` مطلق و خارج از web root قابل استفاده است.
- Clinic/Veterinary از composition این ماژول مستثنی‌اند و Service نیز آن‌ها را رد می‌کند.

**محدودیت باقی‌مانده:**
- `PRIVATE_STORAGE_PATH` در محیط CI/Production تنظیم نشده؛ upload واقعی در این محیط تست نشده است.
- malware scanning، لینک کوتاه‌عمر، retention و physical purge اجرا نشده‌اند.
- ADR-004-004 برای retention و مدارک حساس باز است.

## 4.2.9 — Workflow & Reporting

**پیاده‌سازی‌شده:**
- workflow history تغییر وضعیت با actor، علت، metadata و scope.
- hook روی transitionهای IndustryVertical، Salon appointment، Hospitality kitchen ticket و Booking.
- domain event outbox با idempotency و claim.
- operational summary شامل وضعیت Booking، موجودی/low stock، Customer فعال، Staff فعال و Notification status.
- API history و summary با Product/Branch scope.

**محدودیت باقی‌مانده:**
- KPIهای دقیق هر محصول، grain، timezone و فرمول‌های مورد تأیید تعریف نشده‌اند.
- Reporting snapshots هنوز با job ساخته نمی‌شوند؛ summary فعلاً query زنده است.
- publisher برای domain event outbox متصل نشده.
- گزارش مالی عمداً null است و از وضعیت سفارش/رزرو استنتاج نمی‌شود.

## APIهای اصلی افزوده‌شده

- `/tenant/products/{productId}/inventory/...`
- `/tenant/products/{productId}/resources`
- `/tenant/products/{productId}/bookings`
- `/tenant/products/{productId}/customers`
- `/tenant/products/{productId}/staff`
- `/tenant/products/{productId}/notifications`
- `/tenant/products/{productId}/notification-templates`
- `/tenant/products/{productId}/documents/...`
- `/tenant/products/{productId}/workflow/...`
- `/tenant/products/{productId}/reports/operational-summary`

مسیرهای write در API با Auth و CSRF محافظت شده‌اند و سرویس‌ها ModuleAccess/Permission و Tenant/Product/Branch scope را enforce می‌کنند. این موضوع جایگزین تست امنیتی مستقل و E2E نیست.

## Hardening تکمیلی در آخرین بازبینی

پس از بازبینی کد و تست‌ها، موارد زیر نیز روی همین شاخه اعمال شدند:

- Stock movement می‌تواند مقدار را از واحد ورودی به واحد پایه همان کالا تبدیل کند؛ API movement فیلد `unit` را می‌پذیرد.
- موجودی رزروشده در برابر sale/consumption/waste/purchase_return مستقیم محافظت می‌شود.
- idempotency رزرو، انتقال، Purchase Receipt و Booking payload را مقایسه می‌کند؛ استفاده مجدد از کلید با payload متفاوت رد می‌شود.
- رزروهای منقضی‌شده با sweep اتمیک آزاد می‌شوند؛ API آن `POST /tenant/products/{productId}/inventory/reservations/expire` است و reserve جدید نیز sweep محدود انجام می‌دهد.
- Resource blackout با رد تعارض رزرو فعال قابل ثبت است؛ API آن `POST /tenant/products/{productId}/resources/{resourceId}/blackouts` است.
- Secure Document فقط subject typeهای ثابت و رکورد موجود در همان Tenant/Product/Branch را می‌پذیرد؛ نام جدول از ورودی کاربر ساخته نمی‌شود.
- تست‌های Integration برای تبدیل واحد، reconciliation، محافظت stock رزروشده، replayهای نامعتبر idempotency، انقضای رزرو، Booking payload و blackout اضافه شده‌اند.
- انتقال موجودی مقصد، branch membership را هم بررسی می‌کند؛ داشتن دسترسی به شعبه مبدأ به‌تنهایی مجوز انتقال به شعبه مقصد نیست.
- Staff assignment replay جزئیات Booking را تطبیق می‌دهد و تغییر payload برای همان reference را رد می‌کند.
- تغییر وضعیت Notification به sent/retry/dead و ثبت delivery event در یک تراکنش انجام می‌شود؛ تست retry و dead-letter اضافه شده است.
- PHP 8.1 syntax check روی commit `546154ff7206fdd05ce6ca1aed18dde4aef00626` موفق شده؛ ماتریس MySQL 8/MariaDB 10.11 هنوز در حال اجراست.

این تست‌ها هنوز جایگزین تست رقابتی چند connection نیستند. Upload/download واقعی سند نیز به تنظیم `PRIVATE_STORAGE_PATH` خارج از web root در محیط اجرا نیاز دارد.

## وضعیت پذیرش

CI نهایی روی HEAD کد `34dbd1c9bfac58b3f90b83986aec51b59ec3ccc9` سبز است: PHP syntax Run #403 موفق؛ Phase 4 Run #218 روی MySQL 8.0 و MariaDB 10.11 موفق؛ migration resumability و canonical schema double-import نیز موفق.

| مورد | وضعیت |
|---|---|
| PHP syntax lint | موفق روی commit کد `34dbd1c9bfac58b3f90b83986aec51b59ec3ccc9` — Run #403 |
| MySQL 8 integration | موفق روی commit کد `34dbd1c9bfac58b3f90b83986aec51b59ec3ccc9` — Run #218؛ MySQL 8.0 و MariaDB 10.11 هر دو موفق |
| MariaDB 10.11 integration | **Success** روی commit `546154ff7206fdd05ce6ca1aed18dde4aef00626`؛ همان ماتریس کامل تست موفق شد |
| Browser E2E | اجرا نشده |
| Concurrency stress tests | اجرا نشده |
| Backup/Restore و Security review مستقل | فاز شش |
| Production migration/deploy | انجام نشده |
| PR #4 | Draft/Open؛ Merge نشده |

## گام‌های باقیمانده برای خروج 4.2

1. رفع تمام شکست‌های PHP/SQL و سبزشدن CI روی HEAD نهایی.
2. تست رقابتی چند connection برای Inventory/Resource/Booking.
3. اتصال Inventory به سفارش/Recipe/Production و migrate موجودی verticalهای واقعی.
4. انتقال رزروهای قدیمی به Resource/Booking و حذف bypassهای عمودی.
5. تعیین تکلیف Financial با ADR؛ تا آن زمان Blocked.
6. راه‌اندازی واقعی Notification adapter و private storage در محیطی که مالک محصول پیکربندی می‌کند.
7. اتصال event outbox و Reporting metrics به جریان‌های واقعی هر Product.
8. تست امنیتی و پذیرش مستقل هر مصرف‌کننده Engine.

**نتیجه:** مرحله 4.2 به‌صورت کامل پذیرفته نشده است. زیرساخت‌های Inventory، Resource/Booking، Customer، Staff، Notification، Workflow/Reporting و Document ایجاد شده‌اند؛ اما تکمیل مصرف‌کننده‌های واقعی و تست‌های رقابتی/عملیاتی هنوز باقی است.
