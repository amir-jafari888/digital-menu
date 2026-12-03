# ممیزی موتورهای مشترک و باقیمانده‌های فاز چهار

تاریخ ممیزی: ۱۴۰۵/۰۹/۱۱  
شاخه بررسی‌شده: `phase-4/industry-products`  
مبنای بررسی: کد و Migrationهای موجود در HEAD شاخه؛ نه صرفاً عنوان PR یا سند طراحی.

## جمع‌بندی اجرایی

فاز چهار از نظر زیرساخت SaaS و برش‌های API اولیه برای ۲۱ صنف پیشرفت قابل توجهی دارد، اما هنوز «۲۱ محصول عملیاتی پذیرفته‌شده» نیست. در شاخه فعلی فقط چهار محصول رستوران، کافه، سالن زیبایی و آموزشگاه سرویس‌های دامنه‌ای نسبتاً اختصاصی دارند؛ ۱۷ محصول دیگر از یک سرویس عمومی با جدول، فیلد و State Machine ثابت استفاده می‌کنند.

در ممیزی، موتور مستقل و قابل استفاده مجدد برای Resource، Customer، Staff، Financial، Notification، Document و Reporting پیدا نشد. برای بخشی از رزروها invariantهای دامنه‌ای مستقیم به سرویس عمودی اضافه شده‌اند، اما Booking Engine عمومی هنوز وجود ندارد. وجود مدل قدیمی Customer یا Order به معنی وجود Shared SaaS Engine با Product/Branch scope نیست.

## وضعیت موتورهای مشترک

| موتور | وضعیت کد فعلی | شواهد و محدودیت اصلی |
|---|---|---|
| Inventory | موجود، ناقص | `InventoryService` و Migration 003 دفتر حرکت و مانده تراکنشی، قفل کالا و جلوگیری از موجودی منفی دارند. اتصال خودکار به سفارش/رسپی، رزرو موجودی، انتقال بین شعب، تأمین‌کننده/خرید، برگشت کامل و valuation حسابداری وجود ندارد. |
| Booking | چند invariant پراکنده، بدون Engine مشترک | `SalonService` نوبت متخصص را کنترل می‌کند؛ `IndustryVerticalService` نیز اکنون ظرفیت تجمیعی سفر، overlap اتاق هتل، overlap ارائه‌دهنده کلینیک/دامپزشکی و رزرو زمان دقیق فضای تالار را کنترل می‌کند. این‌ها هنوز API/مدل مشترک Resource و Availability نیستند. |
| Resource | یافت نشد | مدل مشترک اتاق، فضا، پزشک، دستگاه، خودرو، bay، تیم یا ظرفیت قابل رزرو همراه با availability و conflict resolver وجود ندارد. کنترل‌های فعلی بر اساس فیلدهای هر جدول و قفل ردیف Tenant انجام می‌شوند. |
| Customer | Legacy / ناکافی برای SaaS | `App\\Models\\Customer` به جدول قدیمی `customers` و tenant scope متکی است؛ Product و Branch scope و lifecycle مشترک برای verticalها ندارد. ۱۷ workflow نیز نام و تلفن مشتری را مستقیماً روی رکورد خود ذخیره می‌کنند. |
| Staff | محدود به سالن | `salon_staff` و اعتبارسنجی Membership برای سالن وجود دارد؛ شیفت، مهارت، تخصیص نیرو، مرخصی، چند شعبه و dispatch مشترک وجود ندارد. |
| Financial | محدود | قیمت‌ها در workflowها ثبت می‌شوند و سالن کمیسیون pending می‌سازد. Payment, refund, settlement, ledger, tax, reconciliation و idempotency مالی مشترک وجود ندارد. |
| Notification | یافت نشد | سرویس/صف/قالب/کانال/ترجیح/تلاش مجدد و ثبت delivery برای پیامک، ایمیل یا اعلان پیدا نشد. |
| Document | یافت نشد | مدیریت سند خصوصی با مجوز، مالکیت دامنه، لینک محدود/منقضی‌شونده، نسخه و retention برای قراردادها و مدارک وجود ندارد. |
| Workflow | ابتدایی | `IndustryVerticalService` برای ۱۷ صنف allow-list، validation، state transition و audit دارد؛ اما workflow قابل پیکربندی، تاریخچه مستقل transition، action hooks و SLA engine نیست. |
| Reporting | Legacy / ناکافی | آمار و گزارش‌های موجود عمدتاً روی سفارش/داشبورد قدیمی و tenant scope هستند؛ گزارش دامنه‌ای Product/Branch-aware و استاندارد بین verticalها پیدا نشد. |

## یافته اصلاح‌شده در این برش

### جلوگیری از رزرو هم‌زمان نیروی سراسری در چند شعبه

در `SalonService::bookAppointment` نیروی دارای `branch_id=0` به‌عنوان نیروی سراسری برای همه شعب قابل انتخاب بود، اما جست‌وجوی تداخل فقط شعبه جاری را بررسی می‌کرد. بنابراین یک نیروی سراسری می‌توانست در دو شعبه برای زمان هم‌پوشان رزرو شود.

اصلاح انجام‌شده:
- اگر نیروی سالن به شعبه مشخصی تعلق نداشته باشد (`branch_id=0`)، تداخل در تمام شعب همان Tenant/Product بررسی می‌شود.
- اگر نیرو مختص یک شعبه باشد، بررسی فقط در همان شعبه انجام می‌شود.
- قفل تراکنشی ردیف Staff حفظ شده تا درخواست‌های هم‌زمان برای همان نیرو سریالی شوند.
- تست Integration منفی برای رزرو از شعبه اصلی و تلاش رزرو هم‌زمان از شعبه فرعی اضافه شده است.

این اصلاح به معنی ساخت Booking Engine عمومی نیست؛ فقط یک نقص واقعی در پیاده‌سازی فعلی سالن را می‌بندد.

## محدودیت‌های دامنه‌ای که نباید با تست فعلی اشتباه گرفته شوند

1. تست‌های جدید، ظرفیت تجمیعی سفر را برای رزروهای دارای trip_name و departure_at یکسان کنترل می‌کنند؛ تعریف سفر هنوز Entity مستقل با شناسه و برنامه حرکت نیست.
2. رزرو هتل overlap بازه اقامت برای room_code یکسان را رد می‌کند؛ اتاق هنوز Resource مستقل با امکانات، ظرفیت و availability نیست.
3. کلینیک و دامپزشکی overlap زمانی یک provider_name را رد می‌کنند؛ provider هنوز به Staff/Membership و شیفت واقعی متصل نیست. پرونده درمانی یا داده بیمار/حیوان عمداً خارج از محدوده است.
4. تالار در لحظه انتقال به reserved/confirmed از رزرو مجدد همان space_name و event_at جلوگیری می‌کند؛ مدت رویداد و overlap بازه‌ای هنوز مدل نشده است.
5. کنترل‌های رزرو با قفل ردیف Tenant سریالی می‌شوند؛ این راهکار امن اما coarse است و جایگزین قفل منابع مستقل و availability index نیست.
6. stock_qty در verticalهای پوشاک و پت‌شاپ، به دفتر Inventory مشترک متصل نیست؛ نباید آن را موجودی قابل حسابرسی تلقی کرد.
7. وضعیت‌های سفارش قنادی/گل‌فروشی/خشکشویی و سایر صنف‌ها به تنهایی به معنی اتصال به مواد اولیه، آیتم‌های مجزا، تحویل جزئی یا عملیات انبار نیست.
8. قیمت روی رکورد رزرو/سفارش به معنی پرداخت یا تسویه موفق نیست.
9. فیلدهایی مثل assigned_staff و assigned_technician متن هستند، نه تخصیص به عضو واقعی Tenant با مجوز و availability.
10. UI عملیاتی نهایی و Dashboard Engine عمداً خارج از این PR هستند؛ فاز دو همچنان Skip است.

## کارهای قابل انجام در ادامه فاز چهار

### قابل پیاده‌سازی بدون تصمیم سیاستی جدید
- ساخت Booking/Resource Engine عمومی با مدل منابع، بازه availability، ظرفیت، conflict locking و تست هم‌زمانی؛ سپس مهاجرت کنترل‌های فعلی و verticalهای رزروی به آن.
- ساخت Staff/Assignment primitives متصل به Membership و Branch scope؛ افزودن shift/availability در برش مستقل.
- اتصال inventory variantهای پوشاک و پت‌شاپ به Inventory Ledger، با SKU و unit و stock movements.
- اتصال مصرف مواد و رسپی به سفارش/تولید پس از طراحی Recipe/BOM عمومی.
- افزودن Customer domain service با Product/Branch scope و سیاست deduplication روشن، بدون ادغام داده‌های حساس متفاوت در یک مدل مبهم.
- تکمیل lifecycleهای دامنه‌ای با history و APIهای detail/update/archive محدود و تست‌های منفی.
- افزودن Reporting read models فقط بعد از تثبیت grain و تعریف metric هر صنف.

### نیازمند تصمیم یا تخصص مالک محصول
- پرونده پزشکی/دامپزشکی، consent، retention، emergency access و حذف امن.
- مدارک هویتی مسافر و مشتری، دسترسی و دوره نگهداری.
- قراردادها و فایل‌های خصوصی و سیاست اشتراک/تحویل.
- قواعد مالی، واحد پول، مالیات، تسویه، refund و مرجع پرداخت.
- قوانین تجاری و پذیرش نهایی هر صنف، پلن‌ها و قیمت‌گذاری.

## معیار اعلام پایان فاز چهار

فاز چهار هنوز قابل اعلام پایان نیست. حداقل باید:
- Booking/Resource conflict و concurrency برای همه رزروهای واقعی تست شود.
- Inventory به سفارش/تولید و عملیات واقعی صنف‌های موجودی‌محور وصل شود.
- Customer/Staff/Financial/Notification/Document/Reporting بر اساس نیاز واقعی هر صنف تعیین تکلیف شوند.
- tenant/product/branch isolation، permission و entitlement در مسیرهای جدید تست شوند.
- CI روی HEAD نهایی MySQL و MariaDB موفق باشد.
- Browser E2E و بازبینی امنیتی مستقل در محیط مناسب انجام شوند.
- پذیرش محصولی و سیاست داده حساس از پیاده‌سازی فنی جدا نگه داشته شوند.

هیچ Migration روی دیتابیس واقعی، انتشار Product، Deploy یا Merge این PR در این برش انجام نشده است.


---

## به‌روزرسانی ممیزی پس از پیاده‌سازی مرحله 4.2

جدول وضعیت اولیه بالا snapshot پیش از اجرای Shared Engineها است و دیگر توصیف‌کننده وضعیت فعلی کد نیست. از تاریخ 2026-12-02، Migrationهای 005 تا 011 و سرویس‌های زیر اضافه شده‌اند:
- Inventory: warehouse/reservation/transfer/purchase/unit conversion/idempotency/reconciliation primitives.
- Resource/Booking: resources/availability/capacity/multi-resource bookings.
- Customer: product/branch scoped profiles and explicit contact consent.
- Staff: membership-linked profiles, skills, shifts, time off and booking-backed assignments.
- Notification: consent-gated outbox, templates, retries and delivery state.
- Workflow/Reporting: shared history, domain event outbox and operational summary.
- Document: private storage contract, access authorization, version chain and soft delete.

برای جزئیات واقعی، مسیر API، محدودیت‌ها و موارد باقی‌مانده به [گزارش پیاده‌سازی مرحله 4.2](phase-4-shared-engines-implementation-fa.md) مراجعه شود. این Engineها هنوز همه مصرف‌کننده‌های vertical را migrate نکرده‌اند؛ بنابراین وضعیت «موجود» نباید با «تکمیل عملیاتی تمام محصولات» اشتباه شود.

CI روی HEAD کد `34dbd1c9bfac58b3f90b83986aec51b59ec3ccc9` موفق بوده است:
- PHP syntax: Run #403 — success
- Phase 4 industry products: Run #218 — MySQL 8.0 و MariaDB 10.11 هر دو success
- Migration resumability و canonical schema double-import — success

پس از این commit، فقط اسناد وضعیت به‌روزرسانی شده‌اند و تغییر اجرایی جدیدی به کد اضافه نشده است.
