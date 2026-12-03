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

## اتصال‌های عملیاتی افزوده‌شده در بازبینی بعدی

### Inventory → سفارش و تولید آشپزخانه
- جدول Recipe/BOM با نگاشت محصول کاتالوگ قدیمی به اقلام Inventory همان Tenant/Product/Branch اضافه شد.
- APIها:
  - `GET /tenant/products/{productId}/inventory/recipes`
  - `POST /tenant/products/{productId}/inventory/recipes/{catalogProductId}`
- شروع اولین انتقال Kitchen Ticket از `queued` به `preparing` مواد recipe را در همان تراکنش کم می‌کند.
- اگر موجودی آزاد کافی نباشد، هم transition تیکت و هم تمام movementها rollback می‌شوند.
- هر تیکت حداکثر یک Recipe Consumption دارد؛ retry همان transition موجودی را دوباره کم نمی‌کند.
- این برش فعلاً برای Restaurant/Cafe و کاتالوگ قدیمی `products/order_items` است. Variant پوشاک، Pet Shop و production workflow قنادی/گل‌فروشی/خشکشویی هنوز مصرف‌کننده‌های بعدی‌اند.

### Resource/Booking → Salon و رزروهای عمودی
- هر نیروی جدید سالن یک Resource مشترک می‌گیرد؛ هر Appointment به Booking مشترک و Resource نیروی مربوط متصل می‌شود.
- انتقال Appointment به completed/canceled/no_show با Booking در یک تراکنش sync می‌شود.
- Appointment از CRM Customer موجود پشتیبانی می‌کند؛ ایجاد یا dedupe خودکار مشتری انجام نمی‌شود.
- Migration 013، Resource و Bookingهای مربوط به رکوردهای قبلی سالن را backfill می‌کند.
- برای ۱۷ vertical، API عمومی اتصال رکورد به Resource/Booking اضافه شد. مصرف‌کننده باید Resource واقعی و بازه زمانی دقیق را صریحاً ارسال کند؛ سیستم از نام اتاق/پزشک/فضا یا SLA زمان پایان حدس نمی‌زند.
- API: `POST /tenant/products/{productId}/industry-workflow/{recordId}/links/booking`
- برش Hotel در Integration Test یک room Resource، Booking و CRM guest را به Reservation متصل می‌کند.

### Customer/Staff → جریان‌های عملیاتی ۲۱ صنف
- Sidecar جدول `industry_record_links` برای اتصال امن و بدون تغییر جدول هر vertical اضافه شد.
- APIهای:
  - `GET /tenant/products/{productId}/industry-workflow/{recordId}/links`
  - `POST /tenant/products/{productId}/industry-workflow/{recordId}/links`
- اتصال Customer فقط با شناسه CRM موجود و در همان Tenant/Product/Branch انجام می‌شود.
- تخصیص Staff با Staff Profile موجود، Membership/Branch scope و Resource availability اعتبارسنجی می‌شود و Booking قابل ردیابی می‌سازد.
- برای staff assignment، زمان شروع و پایان باید صریح باشد؛ از `scheduled_at` یا `sla_due_at` بدون قرارداد محصولی مدت کار استنتاج نمی‌شود.
- Staff assignment و Booking در تراکنش واحد ثبت می‌شوند؛ retry با payload متفاوت رد می‌شود.
- Staff Profile با branch scope برابر all می‌تواند در شعبه‌های مجاز استفاده شود؛ Membership محدود به شعبه، tenant-wide ثبت نمی‌شود.

### تست‌های رقابت چند connection
- `tests/Integration/InventoryConcurrencyWorker.php` دو process مستقل با connection مستقل DB اجرا می‌کند.
- Race موجودی: دو مصرف هم‌زمان برای یک واحد موجودی باید دقیقاً یک موفقیت و یک conflict داشته باشند.
- Race رزرو: دو درخواست هم‌زمان برای Resource ظرفیت ۱ باید دقیقاً یک Booking موفق بسازند.
- تست Recipe، replay، shortage rollback، Salon bridge، CRM/Staff link و Tenant/Branch isolation نیز اضافه شده‌اند.
- این تست‌ها به‌صورت کد اضافه شده‌اند؛ نتیجه نهایی‌شان فقط پس از CI روی HEAD جاری قابل اعلام است.

## وضعیت پذیرش

آخرین baseline تأییدشده پیش از اتصال‌های جدید، commit `34dbd1c9bfac58b3f90b83986aec51b59ec3ccc9` بود. روی commit `72a1b42147bfdcfa422dc97c2297e8cfe2803de1` ماتریس MySQL/MariaDB موفق شد اما PHP lint به‌علت backslash اضافی در SalonService شکست خورد؛ آن خطا در `c0e8903d8f96667218786ac7e1dc19dfa9a51bb3` اصلاح شد. تغییرات بعدی شامل migrationهای 012 تا 014، Recipe/BOM، concurrency worker و vertical links هنوز روی HEAD جاری CI نهایی ندارند؛ بنابراین هیچ‌یک از تست‌های جدید را فعلاً Success اعلام نمی‌کنیم.

| مورد | وضعیت |
|---|---|
| PHP syntax lint | baseline قبلی موفق؛ اجرای HEAD جدید Pending |
| MySQL 8 integration | baseline قبلی موفق؛ Recipe، Salon bridge و concurrency جدید Pending روی HEAD جاری |
| MariaDB 10.11 integration | baseline قبلی موفق؛ migrationهای 012–014 و تست‌های جدید Pending روی HEAD جاری |
| Browser E2E | اجرا نشده |
| Concurrency stress tests | workerهای دو-process به تست‌ها اضافه شدند؛ اجرای CI روی HEAD جاری Pending |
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


## اجرای تکمیلی مستقل از تصمیم مالک محصول — 2026-12-02

این بخش وضعیت تغییرات انجام‌شده پس از گزارش قبلی را ثبت می‌کند؛ موارد تصمیم‌محور مالی/حقوقی یا وابسته به تنظیمات محیط اجرا عمداً حدس زده نشده‌اند.

### تغییرات اجرایی

- Workflow CI قدیمی `.github/workflows/php-lint.yml` با تعداد واقعی ۱۴ migration هماهنگ شد. دو assertion قدیمی که پس از اضافه‌شدن Migrationهای 012 تا 014 هنوز ۱۱ را انتظار می‌کشیدند اصلاح شدند؛ مرحله replay پس از حذف و اجرای مجدد دو migration نیز مقدار نهایی ۱۴ را بررسی می‌کند.
- تست رقابت موجودی و Booking از دو به چهار process مستقل با connection جداگانه DB افزایش یافت. برای هر race دقیقاً یک عملیات موفق و سه conflict مورد انتظار لازم است.
- تست CRM منفی برای جلوگیری از خواندن Customer متعلق به Branch دیگر اضافه شد؛ تست Tenant/Product isolation قبلی حفظ شده است.
- تست Notification اضافه شد که اگر consent بعد از enqueue و قبل از claim لغو شود، پیام به worker تحویل نمی‌شود و Outbox به dead می‌رود.
- `WorkflowReportingService::recordTransition` اکنون علاوه بر history، رویداد `workflow.transitioned` را در همان transaction در `domain_event_outbox` ثبت می‌کند؛ کلید idempotency بر پایه شناسه history ساخته می‌شود تا rollback transition، event یتیم باقی نگذارد.
- برای Domain Eventها بازیابی claimهای processing منقضی‌شده و مسیر `markDomainEventFailed` با retry/backoff و dead-letter اضافه شد.
- تست Integration، تولید خودکار event در transition، idempotency، رد payload متفاوت، جداسازی Tenant/Product، claim/publish و dead-letter را بررسی می‌کند.

### شواهد CI روی کد
- تست‌های رقابت چهار process مستقل علاوه بر stock consumption و Booking، دریافت Purchase Receipt و ارسال/دریافت Transfer را هم پوشش می‌دهند؛ هر دو دیتابیس در اجرای نهایی موفق شدند.
- تست Workforce تأیید می‌کند time-off به Resource blackout تبدیل می‌شود و مرخصی هم‌پوشان با assignment فعال رد می‌شود؛ پنجره overnight در Staff و Resource تا تصویب timezone/DST policy رد می‌شود.
- تست Secure Document با فایل خصوصی fixture، مجوز دانلود، checksum، جداسازی Tenant/Product، soft-delete و access audit را بررسی می‌کند؛ upload واقعی HTTP هنوز در این محیط اجرا نشده است.
- مسیر تکراری POST برای Resource blackout از API حذف شد؛ `SecureDocumentService::softDelete` نیز تغییر وضعیت و ثبت audit را در یک transaction انجام می‌دهد.

HEAD کد تأییدشده در زمان این گزارش: `d715dcbc64abdfd06cd3ade9d3dabb41f0e27f5a` (پس از آن فقط مستندات تغییر کرده‌اند).

- PHP syntax و SaaS Core smoke tests: موفق — [Run #46985709453](https://github.com/amir-jafari888/digital-menu/actions/runs/46985709453)
- Phase 4 integration: موفق — [Run #46985709503](https://github.com/amir-jafari888/digital-menu/actions/runs/46985709503)
- ماتریس MySQL 8.0 و MariaDB 10.11، migration/replay، SaaS Core، Industry Modules، Industry Products، Industry Verticals و canonical fresh-install در Workflow فاز چهار اجرا شده‌اند.
- تست‌های چهار process مستقل Inventory و Booking و تست‌های جدید Outbox/CRM/Notification در همان اجرای موفق Integration قرار دارند.

### محدودیت‌های باقیمانده — همچنان باز

1. Variantهای تخصصی پوشاک و اتصال SKUهای عمودی به Inventory Ledger؛ همچنین production/consumption قنادی، گل‌فروشی و خشکشویی.
2. raceهای چند process برای transfer و purchase receipt و تست stress طولانی‌تر.
3. مهاجرت end-to-end رزروهای Travel، Clinic/Veterinary، Event، Education و Photography به Resource/Booking؛ اتصال API عمومی به‌تنهایی مصرف‌کننده کامل محسوب نمی‌شود.
4. CRM tags و interaction timeline، deduplication/merge، و اتصال مستقیم به Order/Invoice/Support. تشخیص/ادغام خودکار هویت بدون سیاست مصوب انجام نمی‌شود.
5. اتصال کامل Staff به workflowهای تعمیر/مأموریت/سفارش و commission engine؛ محاسبه commission به قواعد مالی نیاز دارد.
6. Notification provider adapter/worker و delivery receipt واقعی؛ هیچ پیام واقعی با credential سرویس خارجی ارسال نشده است.
7. اجرای upload/download واقعی Document در محیط دارای `PRIVATE_STORAGE_PATH` خارج از web root؛ malware scanning، signed URL و retention/purge باز هستند.
8. اتصال downstream consumerها به Domain Event Outbox و تکمیل Reporting read modelها، pagination/filter و KPIهای اختصاصی.
9. Financial Engine همچنان Blocked تا تصمیم درباره currency، tax، rounding، refund، ledger و commission.
10. timezone/DST، overnight، buffer و recurring booking تا تعیین ADR-004-005 باز هستند.

### مرز پذیرش

CI سبز به معنی تکمیل مرحله 4.2 نیست. این نتیجه فقط صحت مجموعه تست‌های فعلی روی MySQL 8.0 و MariaDB 10.11 را ثابت می‌کند. مهاجرت تمام مصرف‌کننده‌ها، تست محیط واقعی فایل/Provider، سیاست‌های مسدودشده و معیارهای خروج هر Engine همچنان باید تکمیل شوند. PR #4 همچنان Draft/Open است و Merge یا Production migration/deploy انجام نشده است.


### تکمیل‌های مستقل جدید در ادامه کار

- Migration افزایشی `015_customer_crm_tags_timeline.sql`، جدول‌های `customer_tags`، `customer_tag_assignments` و `customer_interactions` را اضافه می‌کند. API و Service برای ساخت/فهرست Tag، اختصاص/حذف Tag و ثبت/خواندن Interaction Timeline اضافه شده‌اند. Timeline فقط خلاصه تعامل را نگه می‌دارد؛ پیام خام یا داده درمانی ذخیره نمی‌شود. Idempotency در سطح Tenant/Product/Branch enforce می‌شود.
- `ResourceBookingService::rescheduleBooking` و endpoint مربوط اضافه شده‌اند. رزرو در transaction قفل می‌شود، همه Resourceهای تخصیص‌یافته دوباره availability-check می‌شوند (با exclude کردن همان Booking از محاسبه ظرفیت)، سپس زمان جدید و audit/domain history در همان transaction ثبت می‌شود.
- Integration test برای tag assignment idempotency، branch/tenant isolation، interaction replay و reschedule موفق/متعارض اضافه شده است.
- Migration replay count و canonical schema checks از ۱۴ به ۱۵ تغییر کرده‌اند. CI روی commit فعلی در حال اجراست؛ تا پایان اجرای هر دو دیتابیس، این برش‌ها هنوز Accepted اعلام نمی‌شوند.


### اتصال Variant به Inventory Ledger — Migration 016

- جدول industry_inventory_links برای اتصال یک‌به‌یک رکوردهای apparel_variants و petshop_catalog_items به inventory_items اضافه شد.
- APIهای GET/POST برای مشاهده و ایجاد لینک زیر مسیر industry-workflow/{recordId}/links/inventory اضافه شدند.
- لینک فقط با SKU یکسان و تطبیق دقیق Tenant/Product/Branch پذیرفته می‌شود؛ هر Inventory Item فقط به یک رکورد صنفی متصل می‌شود.
- پس از اتصال، stock_qty در پوشاک و پت‌شاپ projection دفتر Inventory است و در همان transaction هر movement به‌روزرسانی می‌شود.
- موجودی قبلی عمداً خودکار import نمی‌شود؛ اپراتور باید موجودی را در Ledger با purchase/adjustment ثبت کند و سپس Variant را لینک کند تا از دوباره‌شماری جلوگیری شود.
- تست Integration برای هر دو صنف، همگام‌سازی مانده پس از consumption و رد لینک بین شعب اضافه شد.
- Migration replay count به ۱۶ و canonical schema/CI assertions به‌روزرسانی شدند.


### Notification transport و worker

- قرارداد NotificationTransportAdapter و پیاده‌سازی Webhook HTTPS با Bearer token، TLS verification، timeout و عدم دنبال‌کردن redirect اضافه شد.
- NotificationWorker پیام‌ها را از outbox claim می‌کند، از adapter تحویل می‌گیرد و نتیجه را sent یا retry/dead ثبت می‌کند.
- CLI command به‌صورت tenant/product/branch scoped اضافه شد: bin/notifications-worker.php. اجرا نیازمند user مجاز و envهای NOTIFICATION_WEBHOOK_URL و NOTIFICATION_WEBHOOK_TOKEN است.
- Integration test با fake adapter مسیر claim → send → markSent را پوشش می‌دهد. ارسال واقعی تا فراهم‌شدن endpoint و credential محیط اجرا تأیید نشده است.


### Workflow history pagination

- endpoint تاریخچه workflow اکنون cursor-based pagination با before_id، next_cursor و has_more دارد؛ cursor از id رویداد استفاده می‌کند و از تکرار رکورد بین صفحه‌ها جلوگیری می‌کند.
- Integration test صفحه اول/دوم و عدم تکرار event را پوشش می‌دهد. Operational reporting read modelها و KPIهای محصولی همچنان باز هستند.


### ادامه تکمیل مستقل Shared Engines — Migrations 017 تا 020

**Migration 017 — Resource buffers و recurring booking**
- جدول‌های resource_booking_policies و booking_recurrence_groups/instances اضافه شدند.
- buffer_before/after برای هر Resource در محاسبه ظرفیت، blackout و availability اعمال می‌شود؛ policy ساخت Resource و listing اتمیک/قابل مشاهده است.
- رزروهای daily/weekly با interval، ۲ تا ۵۲ occurrence، کلید سری و payload hash ساخته می‌شوند؛ همه occurrenceها در یک transaction ثبت می‌شوند یا کل سری rollback می‌شود. سری replay idempotent و payload تغییرکرده رد می‌شود.
- تست Integration buffer adjacency، ساخت سری، replay و payload mismatch را پوشش می‌دهد.

**Migration 018 — Generic Inventory Production Engine**
- Recipe عمومی با یک خروجی Inventory Item و چند component ساخته می‌شود.
- اجرای batch، component stock را با رعایت reserved quantity مصرف و خروجی را در همان transaction تولید می‌کند؛ movementهای consumption/production در Inventory Ledger ثبت می‌شوند.
- batch idempotency و snapshot immutable خطوط ورودی/خروجی با مقدار و unit cost ثبت می‌شود؛ مانده هر دو سمت با reconciliation تست می‌شود.
- اتصال این engine به workflowهای bakery/florist/laundry هنوز کار اتصال Verticalهاست؛ valuation و بهای تمام‌شده عمداً وارد نشده است.

**Migration 019 — Secure Document signed downloads**
- token فقط به‌صورت SHA-256 hash ذخیره می‌شود؛ لینک single-use و TTL محدود ۶۰ تا ۹۰۰ ثانیه دارد.
- مصرف token، بررسی وضعیت سند، audit و checksum/size verification پیاده شده؛ endpoint عمومی rate-limited و فایل همیشه به‌صورت attachment با nosniff/no-store تحویل می‌شود.
- Integration test موفقیت، checksum و رد استفاده مجدد token را پوشش می‌دهد.

**Migration 020 — Notification Event Routes**
- mapping tenant/product/branch-scoped از booking workflow action به template قابل تنظیم اضافه شد.
- consumer رویداد را claim می‌کند، booking و customer را در scope جاری resolve می‌کند، consent channel/purpose را پیش از enqueue بررسی می‌کند و idempotency را با event id enforce می‌کند.
- route config API و CLI worker اضافه شدند؛ ارسال provider همچنان از worker/adapter مستقل و credential محیط اجرا استفاده می‌کند.
- Integration test مسیر booking.created → event consumer → Notification Outbox را پوشش می‌دهد.

**Staff hardening:** ثبت shiftهای هم‌پوشان برای یک Staff Profile در هر Branch رد می‌شود و تست منفی اضافه شده است.

**CI:** آخرین backend commit `89088836aa5f361856e15837388859df1e95e5a6` روی PHP 8.1، MySQL 8.0 و MariaDB 10.11 سبز است؛ migration replay و canonical schema نیز در workflowها از ۲۰ migration پشتیبانی می‌کنند.
### تکمیل مستقل جدید — رقابت Production و مصرف‌کننده‌های اعلان عمودی

- تست هم‌زمانی چهار process مستقل اصلاح شد: سد شروع فقط پس از آماده‌شدن هر چهار worker آزاد می‌شود؛ پیش از این، شرط آزادسازی پس از آماده‌شدن دو worker بود و هم‌زمانی چهارطرفه تضمین نمی‌شد.
- سناریوی رقابت Production Batch اضافه شد: چهار worker برای مصرف یک واحد ماده اولیه از یک Recipe رقابت می‌کنند؛ انتظار تست دقیقاً یک موفقیت، سه conflict، یک Batch، یک واحد خروجی و reconciliation متوازن برای ماده اولیه و خروجی است.
- NotificationEventRoutingService اکنون علاوه بر booking از salon_appointment و ۱۷ aggregate عمودی پشتیبانی می‌کند. شناسه جدول از allowlist ثابت سمت کد می‌آید؛ resolver عمودی فقط با industry_record_links و تطبیق Tenant/Product/Branch/industry_slug به CRM Customer متصل می‌شود. رویداد بدون CRM link یا consent معتبر skip می‌شود؛ هیچ داده درمانی از Clinic/Veterinary وارد متغیرهای اعلان نمی‌شود.
- Integration test مسیر salon_appointment.status.changed → CRM consent → Notification Outbox را پوشش می‌دهد. سایر aggregateهای pilot مانند Kitchen Ticket و Education هنوز consumer اختصاصی ندارند.
- Secure Document از قبل allowlist ثابت subject typeهای pilot و ۱۷ vertical را دارد؛ دسترسی به subject در Tenant/Product/Branch جاری مجدداً اعتبارسنجی می‌شود. Upload واقعی همچنان به PRIVATE_STORAGE_PATH در محیط runtime وابسته است.
- CI روی HEAD کد febc15861db3f780e561284a319a22313c9cdd3d موفق شد:
  - PHP 8.1 syntax و policy — https://github.com/amir-jafari888/digital-menu/actions/runs/46996468329
  - Phase 4 Integration — https://github.com/amir-jafari888/digital-menu/actions/runs/46996468334
  - Integration شامل MySQL 8.0 و MariaDB 10.11، migration/replay، SaaS Core، Industry Modules، Industry Products، Industry Verticals و canonical schema validation است.
- PR #4 همچنان Draft/Open است؛ Merge و Production migration/deploy انجام نشده‌اند.

### آخرین اصلاح پذیرش و قفل محدوده — 2026-12-02

- تست گزارش عملیاتی گسترش یافت: دسترسی گزارش از Tenant/Product دیگر باید رد شود و گزارش Branch فرزند نباید رزروها، موجودی، مشتری یا نیروی Branch والد را افشا کند.
- کد این تست در commit 044cdd40c03cde522d8ceef0f6c28d2a02c56c63 ثبت شد.
- CI روی همین commit موفق شد:
  - PHP syntax/policy: Run #46997224598
  - Phase 4 integration: Run #46997224490؛ MySQL 8.0 و MariaDB 10.11، تمام Integration suites و canonical schema validation
- PR #4 هنوز Draft/Open و Merge نشده است.
- محدوده 4.2 در بخش «قفل محدوده و دفتر نهایی خروج» در PHASE_4_REMAINING_ROADMAP_FA.md تثبیت شد. موارد باز جدید نیستند؛ همه از چک‌لیست و گزارش قبلی همین مرحله تجمیع شده‌اند. بعد از این، زیرکار جدید به فهرست سطح‌بالا اضافه نمی‌شود و فقط زیر یکی از ردیف‌های ثابت پیگیری خواهد شد.
- **وضعیت مرحله همچنان In Progress است.** تست گزارش جدید پذیرفته شده، اما اتصال‌های عملیاتی و تست‌های پذیرش مندرج در دفتر ثابت هنوز تکمیل نشده‌اند؛ بنابراین اعلام بسته‌شدن 4.2 در این لحظه نادرست است.

---

## وضعیت نهایی اجرای موارد بدون نیاز به تصمیم مالک — 2026-12-03

این وضعیت به همان هشت حوزه ثابت بالا متصل است و scope را گسترش نمی‌دهد.

1. **Inventory — Accepted for implemented flows**
   - Bakery order به recipe صریح متصل است و transition به in_production، batch را در همان transaction اجرا می‌کند.
   - Customer Return و Supplier Return دارای draft/post/cancel، idempotency، کنترل موجودی رزروشده و ledger reconciliation هستند.
   - Backfill legacy stock برای Apparel و Pet-shop به‌صورت opt-in، unit-mapped و idempotent آماده و تست شده است.
   - Multi-item transfer، multi-component production، multi-warehouse/branch reconciliation و race تست شده‌اند.
   - Florist/Laundry production طبق ADR-4.2-004/005 متوقف است؛ اجرای backfill روی tenant واقعی هم نیازمند unit map و تأیید اپراتور است.

2. **Resource/Booking — Accepted for implemented consumers**
   - اتصال Resource/Booking برای Travel، Auto Repair، Car Wash، Clinic، Veterinary، Bakery، Florist، Laundry، Photography، Event Venue و Service Company تست شده؛ Salon و Hotel نیز تست‌های قبلی دارند.
   - cancel/complete عمودی، Booking مشترک را هم‌زمان آزاد/تکمیل می‌کند.
   - Education classroom resource mapping طبق ADR-4.2-003 متوقف است.

3. **CRM — Accepted for supported operational aggregates**
   - CRM link برای vertical records، Kitchen Ticket و Education Student با scope و consent check برقرار است.
   - CRM order mapping و Support طبق ADR-4.2-001/002 مسدودند؛ داده legacy محصول را مشخص نمی‌کند و Support aggregate موجود نیست.

4. **Staff — Accepted**
   - Vertical work item به staff assignment و booking متصل می‌شود.
   - تکمیل/cancel شدن کار، assignment و booking را همگام می‌کند.
   - dispatch نیروی tenant-wide به branch فرزند و جلوگیری از double-booking بین دو branch تست شده است.

5. **Notification — Accepted for routing/outbox**
   - Consumerهای 17 vertical aggregate به‌علاوه Salon، Kitchen Ticket و Education Enrollment در مسیر event routing قرار دارند.
   - CRM consent و idempotency قبل از enqueue کنترل می‌شود.
   - ارسال واقعی/receipt فقط به endpoint و credential محیط وابسته است (ADR-4.2-011).

6. **Secure Document — Accepted for HTTP storage flow**
   - HTTP multipart upload و HTTP download واقعی در تست اجرا شد؛ private root خارج از document root، hash integrity و single-use signed link کنترل شدند.
   - production storage/scanner و retention/purge طبق ADR-4.2-009/012 باقی می‌مانند.

7. **Workflow/Reporting — Accepted for shared operational scope**
   - Domain Event Outbox، workflow history cursor pagination و operational summary پیاده‌سازی/تست شده‌اند.
   - Tenant/Product/Branch isolation و جلوگیری از نشت parent branch تست شده است.
   - KPIهای اختصاصی و timezone طبق ADR-4.2-010 نیازمند تصمیم هستند.

8. **Acceptance/QA — CI Accepted**
   - PHP 8.1 syntax/policy و integration روی MySQL 8.0 و MariaDB 10.11 موفق‌اند.
   - Migration replay/resumability و canonical schema دوباره‌اجرا شده‌اند.
   - چهار-worker race برای inventory، booking، production، transfer و purchase receipt، به‌همراه multi-item/multi-component flows تست شده‌اند.

### شواهد آخرین HEAD تست‌شده

- Code HEAD: bef503ba6e3720c8006507582fb2e5b0692aa679
- PHP syntax: Run #47001809264 — success
- Phase 4 integration: Run #47001809198 — success
- Migration count: 22
- Migrations افزوده‌شده در این موج: 021_bakery_production_links.sql و 022_inventory_returns.sql
- PR #4: Draft/Open، Merge نشده؛ production migration/deploy اجرا نشده است.

**جمع‌بندی وضعیت:** هیچ مورد فنیِ بدون نیاز به تصمیم مالک در هشت حوزه ثابت، به‌عنوان تسک بازِ پنهان باقی نمانده است. مرحله 4.2 هنوز «بسته نهایی» نیست؛ در وضعیت **Ready for Owner/Environment Acceptance** قرار دارد، چون ADRهای بالا و اجرای backfill روی داده واقعی، خارج از اختیار امن این پیاده‌سازی هستند.
