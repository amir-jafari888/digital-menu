# رودمپ اجرایی باقی‌مانده فاز چهار منوچی

> نسخه: 1.0  
> تاریخ: 2026-12-02  
> شاخه هدف: `phase-4/industry-products`  
> وضعیت کلی: **In Progress**  
> مرجع: `MENUCHI_MASTER_ROADMAP_FA.md` و ممیزی `docs/phase-4-shared-engine-audit-fa.md`

این سند، فاز چهار را از وضعیت فعلی تا پذیرش Backend عملیاتی ۲۱ محصول صنفی خرد می‌کند. وضعیت هر بخش فقط پس از پیاده‌سازی، اجرای تست و بررسی شواهد تغییر می‌کند؛ وجود جدول، API یا CRUD به‌تنهایی به معنی تکمیل محصول نیست.

## قواعد اجرای این رودمپ

1. همه تغییرات این فاز روی شاخه `phase-4/industry-products` انجام می‌شوند؛ قبل از هر تغییر، وضعیت شاخه، PR و CI دوباره بررسی شود.
2. معماری Modular Monolith حفظ می‌شود؛ Shared Engine فقط وقتی ساخته می‌شود که چند صنف واقعاً قواعد دامنه مشترک داشته باشند.
3. Tenant، Product و در صورت نیاز Branch scope در Backend اجباری است. Permission، Entitlement، ModuleAccess، CSRF و اعتبارسنجی ورودی باید در تمام مسیرهای مربوط enforce شوند.
4. Migrationها افزایشی و قابل بازبینی باشند و تغییرات Schema/Seed در `database.sql` مرجع نیز منعکس شوند. فایل canonical فعلی destructive است و روی دیتابیس واقعی Import نمی‌شود.
5. تست مثبت و منفی، isolation بین Tenant/Branch، مرزهای مجوز و سناریوهای رقابتی برای هر قابلیت متناسب با ریسک آن الزامی است.
6. هیچ Product یا Module بدون معیار پذیرش و تأیید صریح منتشر نمی‌شود. هیچ PR بدون اجازه صریح Merge نمی‌شود؛ هیچ Production migration یا deploy بدون مجوز و آمادگی انجام نمی‌شود.
7. اطلاعات درمانی Clinic/Veterinary تا زمان تصویب سیاست داده حساس، retention، دسترسی اضطراری و ممیزی، خارج از محدوده باقی می‌ماند.
8. فاز دو (Dashboard Engine) طبق تصمیم مالک محصول **Skip** است و در این رودمپ اجرا نمی‌شود. UI نهایی داشبورد پس از آماده‌شدن Backend همه محصولات بررسی خواهد شد.

## وضعیت فعلی — نقطه شروع

- [x] چهار برش اولیه API-first برای رستوران، کافه، سالن زیبایی و آموزشگاه ایجاد شده‌اند.
- [x] برای ۱۷ صنف دیگر vertical slice اولیه، جدول دامنه، metadata و API workflow ایجاد شده است.
- [x] Migrationهای افزایشی 003 و 004 و به‌روزرسانی canonical schema ثبت شده‌اند.
- [x] تست‌های Integration اولیه برای ۲۱ محصول و تعدادی از قواعد رزرو اضافه شده‌اند.
- [x] ممیزی وضعیت Shared Engines ثبت شده است.
- [x] اصلاح تداخل رزرو نیروی tenant-wide سالن بین شعب انجام شده است.
- [x] کنترل‌های اولیه ظرفیت سفر، هم‌پوشانی اتاق هتل، ارائه‌دهنده کلینیک/دامپزشکی و رزرو فضای تالار اضافه شده‌اند.
- [x] دو Workflow مربوط به PHP Syntax و Phase 4 روی commit `63544d3e551d7b2717d20bb8df009d3f126eb6df` موفق بوده‌اند (Run #233 و #48).
- [ ] پذیرش نهایی فاز چهار انجام نشده است؛ این موارد هنوز برش‌های اولیه‌اند، نه ۲۱ SaaS کامل و آماده استفاده واقعی.

---

# ترتیب اجرایی

## مرحله 4.1 — تثبیت قراردادها و ماتریس قابلیت‌ها

**وضعیت:** In Review — مستندات baseline آماده؛ تأییدهای محصولی باز

**هدف:** قبل از ساخت Engineهای بیشتر، معلوم شود هر محصول دقیقاً چه عملیات واقعی دارد و کدام قابلیت باید مشترک یا تخصصی بماند.

کارها:
- [x] برای هر ۲۱ محصول، سناریوهای اصلی روزمره را به جریان‌های قابل تست تبدیل کن: ایجاد، ویرایش، لغو، تکمیل، بازگشت/اصلاح و گزارش.
- [x] ماتریس Product × Capability بساز: نیاز قطعی، اختیاری، نامرتبط، وابستگی و اولویت.
- [x] برای هر جریان، Actor/Role، Tenant/Branch scope، وضعیت‌ها، invariants و اثر جانبی را مشخص کن.
- [x] عملیات واقعی هر محصول را از CRUD عمومی تفکیک کن؛ state transition بدون قواعد دامنه، عملیات کامل محسوب نمی‌شود.
- [x] قرارداد API مشترک برای pagination، filtering، sorting، validation errors، idempotency و concurrency را به‌عنوان قرارداد هدف ثبت کن؛ موارد پیاده‌نشده صریحاً علامت‌گذاری شده‌اند.
- [x] مشخص کن کدام قابلیت‌ها از سرویس‌های موجود استفاده می‌کنند و کدام نیازمند Engine جدیدند.
- [x] برای تصمیم‌های دامنه‌ای حساس ADR ثبت کن؛ به‌ویژه داده درمانی، مالی، نگهداری اسناد و سیاست حذف/Retention.

**خروجی‌ها:**
- [ماتریس قابلیت‌های ۲۱ محصول](docs/phase-4-capability-matrix-fa.md)
- [سناریوهای پذیرش ۲۱ محصول](docs/phase-4-acceptance-scenarios-fa.md)
- [قرارداد مشترک API و دامنه](docs/phase-4-api-domain-contract-fa.md)
- [دفتر ADR و تصمیم‌های باز](docs/phase-4-adr-register-fa.md)

**معیار خروج:** baseline فنی و سناریوها مستند شده‌اند. پذیرش نهایی مرحله همچنان منوط به بازبینی ماتریس و انتخاب محصولات پایلوت، و تصمیم‌های مالی/داده حساس است.

## مرحله 4.2 — تکمیل Shared Engines

این مرحله زیربنای محصولات است. Engineها را به ترتیب وابستگی می‌سازیم و پس از هر کدام، حداقل دو مصرف‌کننده واقعی را به آن متصل می‌کنیم؛ اشتراک‌سازی صوری ممنوع است.

**وضعیت کلی مرحله 4.2:** In Progress — Shared Engineهای اصلی و اتصال‌های اولیه عملیاتی پیاده شده‌اند. CI روی HEAD فعلی با PHP 8.1، MySQL 8.0 و MariaDB 10.11 سبز است؛ اما مهاجرت همه مصرف‌کننده‌های صنفی، چند قابلیت دامنه‌ای و پذیرش نهایی همچنان باز است.

**گزارش پیاده‌سازی:** [گزارش دقیق Shared Engines](docs/phase-4-shared-engines-implementation-fa.md)

### 4.2.1 Inventory & Stock Engine

**وضعیت:** In Progress — Recipe/BOM رستوران/کافه، Variant bridge پوشاک/پت‌شاپ و موتور عمومی Production Recipe/Batch با Migration 018 پیاده شده‌اند؛ اتصال production به جریان‌های صنفی و backfill موجودی قدیمی و stress طولانی‌مدت باز است.

- [x] Variant پوشاک و آیتم پت‌شاپ با SKU یکسان به Inventory Item لینک می‌شوند؛ stock_qty فقط projection دفتر موجودی است و بعد از هر movement در همان transaction همگام می‌شود. لینک‌سازی opt-in است و stock قدیمی بدون رسید/adjustment صریح خودکار وارد Ledger نمی‌شود.
- [x] انبارها و محل‌های نگهداری را با Tenant/Branch scope مدل کن.
- [x] رزرو موجودی، آزادسازی رزرو و جلوگیری از فروش بیش از موجودی را اضافه کن.
- [x] انتقال بین انبار/شعبه با مبدأ، مقصد، وضعیت و audit پیاده کن.
- [x] Supplier، Purchase Receipt و movementهای purchase_return/return/adjustment/waste پیاده‌سازی شده‌اند؛ workflow کامل برگشت/مرجوعی end-to-end هنوز باقی است.
- [x] Recipe/BOM محصول کاتالوگ رستوران/کافه به اقلام Inventory متصل است؛ Kitchen Ticket مصرف مواد را idempotent ثبت می‌کند. موتور عمومی Production Recipe/Batch برای چند ورودی و یک خروجی، مصرف و تولید اتمیک، batch idempotency و snapshot خطوط تولید اضافه شده است؛ اتصال این موتور به سفارش‌های قنادی/گل‌فروشی و مصرف مواد خشکشویی در مرحله اتصال Verticalها باقی است.
- [ ] valuation و بهای تمام‌شده را فقط پس از تعیین روش حسابداری موردنیاز پیاده کن.
- [x] تطبیق مانده از دفتر گردش و ابزار reconciliation اضافه کن.
- [x] تست رقابتی چهار process مستقل با connection جدا برای مصرف موجودی، دریافت Purchase Receipt، ارسال/دریافت Transfer، Booking و Production Batch در CI روی MySQL 8.0 و MariaDB 10.11 موفق است؛ رقابت Production روی یک واحد ماده اولیه دقیقاً یک Batch موفق و Ledger متوازن تولید می‌کند؛ stress طولانی‌مدت و سناریوهای چند کالا/انبار باقی‌اند.

**مصرف‌کنندگان اولیه:** رستوران، کافه، پوشاک، پت‌شاپ، قنادی، گل‌فروشی و خشکشویی.

**معیار خروج:** تمام تغییرات موجودی از ledger قابل ردیابی باشند؛ مانده منبع حقیقت مستقل و ناسازگار نداشته باشد.

### 4.2.2 Resource & Availability Engine

**وضعیت:** In Progress — Salon staff/appointments و Hotel room reservations به Resource/Booking وصل شده‌اند؛ API عمومی link برای سایر verticalها موجود است، اما backfill/مصرف end-to-end همه صنف‌ها کامل نیست.

- [x] مدل Resource عمومی با نوع، شناسه، مالکیت، ظرفیت و وضعیت بساز؛ metadata/attributes پیشرفته هنوز محدود است.
- [x] Resource typeهای staff و hotel-room در مصرف‌کننده‌های واقعی فعال شده‌اند؛ مدل عمومی برای سایر انواع وجود دارد. اتصال خودرو، جایگاه تعمیر، دستگاه و فضای رویداد به workflow هر محصول هنوز مرحله‌ای است.
- [x] weekly rule، blackout و buffer قبل/بعد از رزرو در سطح هر Resource پیاده شده‌اند؛ استثناهای تقویمی، overnight و بازه‌های چندروزه scheduled کامل نیستند.
- [x] تخصیص یک یا چند Resource به یک رزرو/کار را پشتیبانی کن.
- [x] ظرفیت، overlap و تخصیص چندمنبعی در سطح سرویس enforce می‌شوند؛ تست رقابت چهار process مستقل Booking روی Resource با ظرفیت یک در CI هر دو دیتابیس موفق است.
- [x] قفل ردیف Resource و محاسبه ظرفیت در تراکنش پیاده شده؛ race چهار worker مستقل برای Booking پوشش داده و CI نهایی سبز است؛ stress طولانی‌مدت باقی است. پنجره‌های overnight تا تعیین timezone/DST صریحاً رد می‌شوند.
- [ ] زمان‌ها فعلاً business-local DATETIME هستند؛ timezone/DST و بازه‌های عبوری از نیمه‌شب تا تصمیم ADR-004-005 Blocked است.
- [x] API بررسی availability و ایجاد رزرو اتمیک ارائه کن.

**مصرف‌کنندگان اولیه:** سالن، کلینیک، دامپزشکی، هتل، آژانس، تالار، عکاسی، تعمیرگاه، کارواش و آموزشگاه.

**معیار خروج:** دو درخواست هم‌زمان نتوانند یک ظرفیت غیرقابل‌اشتراک را بیش از حد تخصیص دهند؛ رزروها به Resource واقعی متصل باشند، نه نام متنی.

### 4.2.3 Booking & Scheduling Engine

- [x] lifecycle رزرو با وضعیت‌های pending/confirmed/canceled/no_show/completed، reschedule اتمیک، buffer و سری رزرو روزانه/هفتگی all-or-nothing با idempotency پیاده شده‌اند؛ policy لغو/جریمه/پیش‌پرداخت و timezone همچنان مسدودند.
- [x] Booking به Customer و چند Resource و به‌صورت ضمنی Staff resource متصل است؛ Branch/Product در رکورد و scope enforce می‌شوند.
- [x] بازه زمانی، ظرفیت، تخصیص چندمنبعی، buffer و recurring booking پایه پیاده شده‌اند.
- [ ] سیاست لغو، مهلت، جریمه و پیش‌پرداخت را به‌صورت قابل پیکربندی و مستقل از Payment پیاده کن.
- [x] رزروهای Salon به Booking مشترک migrate/backfill شده‌اند و Hotel از طریق Resource room به Booking متصل می‌شود؛ Travel/Clinic/Veterinary/Event/Education/Photography هنوز نیازمند migration/consumer اختصاصی‌اند.
- [x] Migration 013، Staff Resource و Salon Bookingهای موجود را backfill می‌کند؛ backfill عمودی سایر محصولات باز است.

**معیار خروج:** منطق رزرو در سرویس عمومی متمرکز باشد؛ vertical فقط قواعد خاص خود را اضافه کند و bypass ناامن نداشته باشد.

### 4.2.4 Customer & CRM Engine

- [x] Customer profile با مرز Tenant/Product/Branch مستقل ایجاد شده؛ هویت cross-product عمداً فعال نیست.
- [ ] سیاست تشخیص تکراری بودن مشتری و ادغام امن رکوردها را تعیین کن.
- [x] اطلاعات تماس و consent با history پیاده شده؛ CRM Tags و Interaction Timeline با Migration 015، API و تست isolation/idempotency اضافه شده‌اند؛ deduplication/merge همچنان باز است.
- [x] دسترسی شعبه‌ای در service enforce شده؛ granular field-level visibility نیازمند تکمیل است.
- [x] CRM customer موجود به Salon Appointment و Vertical Reservation/Workflow record متصل می‌شود؛ اتصال به Order/Invoice/Support و سیاست هویت cross-product باز است.
- [x] sidecar `industry_record_links` و API اتصال صریح CRM customer برای ۱۷ vertical اضافه شد؛ تبدیل خودکار نام/تلفن و dedupe عمداً تا تأیید policy انجام نمی‌شود.
- [x] تست منفی نشت داده Customer بین Tenant/Product و Branch اضافه شده؛ تست جامع همه field-level permissionها همچنان لازم است.

**معیار خروج:** هویت مشتری در جریان‌های مشترک مرجع واحد و scope آن روشن باشد؛ داده تکراری ناخواسته به‌عنوان CRM پذیرفته نشود.

### 4.2.5 Staff, Membership & Workforce Engine

- [x] Staff profile به Membership/User فعال یا contractor بدون User متصل می‌شود.
- [x] job title، skill/proficiency، employment type و workforce permission پیاده شده‌اند.
- [x] Staff Profile tenant-wide با membership scope مجاز در شعبه‌های فرعی قابل استفاده است؛ عضویت محدود به شعبه نمی‌تواند tenant-wide ثبت شود.
- [x] شیفت و time-off به Resource availability/blackout متصل شده‌اند؛ overlap شیفت تکرارشونده برای یک نیرو حتی بین شعب رد می‌شود؛ Integration تست blackout، مرخصی متداخل، شیفت هم‌پوشان و شیفت شبانه را پوشش می‌دهد؛ ظرفیت کاری پیشرفته و dispatch چندشعبه‌ای باقی است.
- [x] Staff assignment به ۱۷ vertical record از طریق sidecar و shared Booking/Resource پشتیبانی می‌شود؛ اتصال هر صنف به جریان کامل سفارش/تعمیر/مأموریت مرحله‌ای است.
- [ ] commission و سهم کار را به رویداد/خدمت تکمیل‌شده متصل کن؛ محاسبه تکراری ممنوع.
- [x] API تخصیص واقعی Staff Profile برای رکوردهای vertical اضافه شد؛ فیلدهای legacy متنی فعلاً برای سازگاری باقی‌اند و باید در موج‌های بعدی deprecated شوند.

**معیار خروج:** تخصیص نیرو قابل اعتبارسنجی، قابل audit و سازگار با Branch/Availability باشد.

### 4.2.6 Financial, Invoice & Payment Boundary

- [ ] مرز قیمت‌گذاری، تخفیف، مالیات، فاکتور، دریافت، پرداخت، استرداد و تسویه را تعریف کن.
- [ ] دفتر مالی با ثبت تغییرناپذیر رویدادهای مالی و ارجاع به سند منبع طراحی کن.
- [ ] وضعیت‌های مالی و reconciliation را از وضعیت سفارش/رزرو جدا کن.
- [ ] idempotency برای ثبت دریافت، refund، commission و callbackهای مالی اضافه کن.
- [ ] پرداخت نقدی/کارت‌خوان/درگاه را به‌عنوان روش پرداخت مدل کن، بدون وابستگی زودهنگام به درگاه فاز پنج.
- [ ] قواعد rounding، واحد پول، تخفیف و مالیات را مستند کن.
- [ ] گزارش‌های مالی را از داده تراکنشی قابل ردیابی تولید کن.
- [ ] تا زمان تأیید قواعد مالی/حسابداری، محاسبات حساس و ادعای انطباق قانونی را نهایی نکن.

**معیار خروج:** هیچ مبلغ یا وضعیت پرداختی صرفاً از یک فیلد متنی workflow نتیجه‌گیری نشود؛ تمام تغییرات مالی قابل ردیابی و idempotent باشند.

### 4.2.7 Notification Engine

- [x] قرارداد Notification، Template، Channel و Recipient پیاده شده است.
- [x] Outbox، retry/backoff، idempotency و delivery status پیاده شده؛ قرارداد Adapter، Webhook HTTPS transport و CLI Worker نیز اضافه شده‌اند؛ ارسال واقعی به endpoint/credential محیط اجرا وابسته است.
- [x] رضایت channel/purpose در enqueue و دوباره هنگام claim بررسی می‌شود.
- [x] مسیر قابل پیکربندی از رویداد workflow برای Booking، Salon Appointment و ۱۷ aggregate عمودی به Notification Template اضافه شده؛ مصرف‌کننده با allowlist ثابت جدول‌ها و CRM sidecar در scope دقیق Tenant/Product/Branch، consent را بررسی می‌کند و پیام را idempotent به Outbox می‌فرستد. aggregateهای pilot دیگر مانند Kitchen Ticket و Education هنوز consumer اختصاصی ندارند.
- [x] Worker، claim، success/failure، retry و dead state با fake adapter در Integration test پوشش داده شده‌اند؛ خطای provider واقعی فقط پس از پیکربندی endpoint/credential قابل آزمون است.
- [x] ارسال از transaction اصلی با Outbox جدا شده و enqueue idempotent است؛ Webhook adapter، worker ارسال و consumer رویداد رزرو به Notification Outbox اضافه شده‌اند. اتصال provider اختصاصی، credential و delivery receipt واقعی باقی است.

**معیار خروج:** رویداد تجاری باعث اعلان قابل ردیابی شود و شکست provider عملیات دامنه را خراب یا تکراری نکند.

### 4.2.8 Secure Document & File Engine

- [x] مالکیت فایل، Tenant/Product/Branch و subject reference با allowlist ثابت برای Booking، CRM، Staff، Inventory، Salon، Education و ۱۷ نوع رکورد عمودی مدل و در scope جاری اعتبارسنجی می‌شود.
- [x] ذخیره خصوصی و download authorization سمت Backend پیاده شده؛ تست Integration مسیر private download، checksum، Tenant/Product isolation، soft-delete و access audit را پوشش می‌دهد. لینک امضاشده single-use با TTL محدود ۶۰ تا ۹۰۰ ثانیه و audit نیز اضافه شده است؛ تست upload واقعی HTTP و اجرای محیطی به PRIVATE_STORAGE_PATH وابسته است.
- [x] allow-list MIME، سقف ۲۰MB، MIME sniffing، نام تصادفی و checksum پیاده شده‌اند.
- [x] version chain، soft delete، access audit و signed download token single-use پیاده شده؛ retention و physical purge تا تصمیم ADR-004-004 Blocked است.
- [x] subject typeهای هتل، تعمیرگاه، املاک، عکاسی و سایر verticalها در allowlist Secure Document ثبت شده‌اند و از permission و scope مشترک اسناد استفاده می‌کنند؛ تست Upload واقعی همچنان وابسته به storage runtime است.
- [ ] داده حساس درمانی را تا تصویب سیاست جداگانه ذخیره نکن.

**معیار خروج:** هیچ فایل خصوصی با دانستن URL یا شناسه قابل دریافت نباشد؛ دسترسی در Backend مجدداً بررسی شود.

### 4.2.9 Workflow & Reporting Engines

- [ ] state machineهای فعلی را از منطق عمومی و قواعد اختصاصی جدا کن.
- [x] workflow history با actor، reason و metadata پیاده شده و به vertical/booking transitionها hook شده است.
- [x] domain event outbox و idempotency پیاده شده و هر workflow transition در همان transaction رویداد تولید می‌کند؛ retry/dead-letter و بازیابی claim منقضی‌شده اضافه شده‌اند؛ consumer اعلان برای Booking، Salon Appointment و ۱۷ aggregate عمودی با consent و CRM scope پیاده و Integration تست شده است؛ aggregateهای pilot دیگر باز هستند.
- [x] operational summary با Product/Branch scope پیاده شده؛ filter/pagination و report read models کامل نیستند.
- [ ] read modelها را از write model جدا نگه دار؛ داده گزارش منبع حقیقت مالی/عملیاتی نیست.
- [ ] KPIهای اختصاصی هر محصول و timezone تا تعریف محصولی و ADR-004-005 باز هستند.
- [ ] تست صحت محاسبات و عدم نشت داده گزارش بین Tenantها اضافه کن.

**معیار خروج:** تغییرات workflow قابل ردیابی باشند و گزارش‌ها از داده scope‌شده و تعریف متریک معتبر تولید شوند.

## مرحله 4.3 — تکمیل محصولات فروش، سفارش و تولید

**محصولات:** رستوران، کافه، پوشاک، پت‌شاپ، قنادی، گل‌فروشی، خشکشویی.

- [ ] رستوران/کافه: چرخه کامل میز/سفارش/آیتم/اصلاح/لغو، kitchen ticket، آماده‌سازی، تحویل و تسویه را تکمیل کن.
- [ ] رستوران/کافه: recipe، مواد اولیه، مصرف موجودی، ضایعات و برگشت را به Inventory متصل کن.
- [ ] پوشاک: variant واقعی سایز/رنگ/SKU، موجودی هر variant، قیمت‌گذاری، سفارش و مرجوعی.
- [ ] پت‌شاپ: کاتالوگ و variant کالا، موجودی، سفارش، مرجوعی و تاریخ‌های حساس کالا در صورت نیاز.
- [ ] قنادی: سفارش سفارشی، مشخصات محصول، زمان تحویل، برنامه تولید، مواد اولیه و ضایعات.
- [ ] گل‌فروشی: سفارش ترکیبی/سفارشی، مواد مصرفی، آماده‌سازی، تحویل و مدیریت موجودی فاسدشدنی در صورت نیاز.
- [ ] خشکشویی: پذیرش اقلام، برچسب/شناسه، مراحل پردازش، کنترل کیفیت، تحویل و محاسبه هزینه.
- [ ] تمام محصولات: تخفیف، مالیات، فاکتور و پرداخت را فقط از مسیر Financial Engine انجام بده.
- [ ] تست چرخه کامل هر محصول و اثر آن روی موجودی/مالی/اعلان را اضافه کن.

**معیار خروج:** هر محصول یک سناریوی end-to-end واقعی از ثبت درخواست تا تحویل/تسویه دارد؛ اثرات موجودی و مالی قابل تطبیق‌اند.

### تکمیل مالکیت Menu و Order — 2026-12-03

- [x] قرارداد Menu به SaaS Product و Order به SaaS Product با ستون nullable و FK صریح پیاده شد؛ order_items.product_id همچنان شناسه آیتم کاتالوگ است.
- [x] API محصول‌محور برای فهرست و ایجاد Menu و انتساب امن منوی legacy اضافه شد.
- [x] داده‌های قدیمی خودکار انتساب نمی‌یابند؛ منوی دارای سفارش تاریخی از مسیر انتساب خودکار رد می‌شود.
- [x] سفارش جدید Product منوی انتخاب‌شده را ثبت می‌کند و آیتم خارج از دسته‌های همان منو را نمی‌پذیرد.
- [x] تست Integration برای ثبت Product در سفارش، رد آیتم منوی دیگر و انتساب صریح legacy اضافه شد.
- [ ] پذیرش کامل چرخه Restaurant/Cafe (ویرایش آیتم، لغو، Kitchen Ticket، تحویل و تطبیق) همچنان باز است.

### اجرای فنی مرحله 4.3 — ثبت تغییرات 2026-12-03

- [x] گل‌فروشی: Material Plan صریح و مختص سفارش اضافه شد؛ مقادیر هر ماده توسط اپراتور در واحد پایه Inventory ثبت می‌شوند و در شروع `preparing` به‌صورت اتمیک مصرف می‌شوند.
- [x] خشکشویی: Material Plan صریح با مبنای `per_item` اضافه شد؛ مقدار مصرف هر قلم لباس باید در Recipe تعیین شود و در شروع `washing` در تعداد اقلام پذیرفته‌شده ضرب می‌شود.
- [x] خشکشویی: هر قلم پذیرفته‌شده شناسه برچسب یکتا، نوع، رنگ و وضعیت اولیه دارد؛ مراحل sorting/washing/drying/ironing، کنترل کیفیت، rework و delivered به‌ازای هر قلم قابل ردیابی است.
- [x] انتقال وضعیت سفارش خشکشویی به مرحله بعد، تعداد برچسب‌ها و وضعیت تمام اقلام را کنترل می‌کند؛ قلم damaged/lost تا تعیین policy تحویل جزئی، مانع تکمیل سفارش می‌شود.
- [x] نبود Recipe، کمبود موجودی آزاد یا غیرفعال‌شدن ماده، transition را رد می‌کند و هیچ مصرف یا تغییر وضعیت نیمه‌کاره باقی نمی‌ماند.
- [x] مصرف برای هر رکورد یکتا است؛ retry و transition تکراری باعث کسر دوباره موجودی نمی‌شود. Recipe پس از مصرف immutable است.
- [x] API مشاهده/ثبت Material Plan برای Florist و Laundry اضافه شد.
- [x] API جزئیات و ویرایش محدود برای رکوردهای Apparel، Pet Shop، Bakery، Florist و Laundry اضافه شد؛ وضعیت Workflow قابل mass-assignment نیست، stock projection فقط از Ledger می‌آید و SKU پس از اتصال به Inventory قابل تغییر نیست.
- [x] فروش/مرجوعی Inventory-backed برای Apparel و Pet Shop اضافه شد: سفارش draft → تأیید همراه با رزرو موجودی → تحویل با مصرف رزرو → لغو با آزادسازی رزرو → مرجوعی جزئی/کامل با برگشت موجودی.
- [x] رزرو و مصرف سفارش در برابر Retry idempotent است؛ کمبود موجودی در مرحله تأیید رد می‌شود، سفارش چندانباره باید به سفارش‌های جدا تقسیم شود و هیچ Payment/Tax/Settlement حدس زده نمی‌شود.
- [x] تست‌های Integration فروش Apparel/Pet Shop: ایجاد idempotent، رزرو موجودی هنگام تأیید، مصرف رزرو هنگام تحویل، آزادسازی هنگام لغو، مرجوعی جزئی/کامل، رد مرجوعی بیش از مقدار فروخته‌شده و Rollback کمبود موجودی.
- [x] Migrationهای افزایشی `023_industry_material_consumption.sql` و `024_industry_commerce_orders.sql`، `025_laundry_item_workflow.sql` و Schema canonical به‌روزرسانی شدند.
- [x] تست‌های Integration برای مصرف per-order گل‌فروشی، مصرف per-item خشکشویی، shortage rollback، عدم مصرف تکراری و audit اضافه شدند.
- [x] تست‌های Integration برای ثبت برچسب هر قلم خشکشویی، یکتایی label، ترتیب پردازش، جلوگیری از جلو رفتن سفارش قبل از تکمیل اقلام، Quality Rework و تحویل قلم‌به‌قلم اضافه شدند.

**مرز این تغییر:** این پیاده‌سازی مقدار مصرف را حدس نمی‌زند؛ مقدار هر ماده باید به‌صورت صریح در Material Plan همان سفارش ثبت شود. هنوز چرخه کامل سفارش/اصلاح/لغو، کنترل کیفیت و تحویل هر دو محصول و پذیرش End-to-End همه هفت محصول تکمیل و تأیید نشده است. قواعد مالی و اتصال سفارش‌های legacy به Product نیز بدون تصمیم مالک تغییر نمی‌کنند.

**APIها:**
- `GET /tenant/products/{productId}/industry-workflow/{industry}/{recordId}/materials`
- `POST /tenant/products/{productId}/industry-workflow/{industry}/{recordId}/materials`
- `GET /tenant/products/{productId}/industry-workflow/{recordId}`
- `PUT /tenant/products/{productId}/industry-workflow/{recordId}`
- `POST /tenant/products/{productId}/commerce/orders`
- `GET /tenant/products/{productId}/commerce/orders/{orderId}`
- `POST /tenant/products/{productId}/commerce/orders/{orderId}/transition`
- `POST /tenant/products/{productId}/commerce/orders/{orderId}/returns`
- `GET /tenant/products/{productId}/industry-workflow/laundry/{recordId}/items`
- `POST /tenant/products/{productId}/industry-workflow/laundry/{recordId}/items`
- `POST /tenant/products/{productId}/industry-workflow/laundry/{recordId}/items/{itemId}/transition`

### نتیجه اجرای Scope Freeze مرحله 4.3 — 2026-12-03

**وضعیت فنی:** تمام کارهای مستقل از تصمیم مالک که در این نوبت قابل پیاده‌سازی و تست بودند، انجام شده‌اند. این وضعیت به معنی پذیرش نهایی مرحله نیست؛ موارد Owner/Environment Gate پایین‌تر باز هستند.

**موارد تکمیل و تست‌شده:**
- [x] مالکیت صریح Menu و Order به SaaS Product؛ شناسه `order_items.product_id` همچنان شناسه کالای کاتالوگ است.
- [x] پنل کاتالوگ، دسته‌بندی و منو در محدوده Product؛ منوی عمومی فقط وقتی قابل سفارش است که مالکیت Product معتبر و فعال داشته باشد.
- [x] عدم انتساب خودکار داده‌های Legacy؛ منوی قدیمی دارای سفارش تاریخی از انتساب خودکار رد می‌شود.
- [x] ثبت سفارش عمومی با idempotency key و request hash؛ retry یکسان همان سفارش را برمی‌گرداند و payload متفاوت با همان کلید رد می‌شود.
- [x] اصلاح اقلام سفارش با replay امن و snapshot قبل/بعد در Audit؛ اصلاح بعد از تأیید یا ایجاد Kitchen Ticket مسدود است.
- [x] سفارش رستوران/کافه از منوی محصول‌محور، اعتبارسنجی کامل اقلام و رد سبد ناقص/نامعتبر.
- [x] اصلاح اتمیک اقلام سفارش در وضعیت pending، جلوگیری از اصلاح پس از تأیید یا ورود به صف آشپزخانه، و ثبت snapshot قبل/بعد در Audit.
- [x] Idempotency اصلاح سفارش با replay امن؛ retry یک اصلاح یکسان قیمت snapshot را تغییر نمی‌دهد.
- [x] Product Isolation در Kitchen Ticket و Recipe Consumption؛ انتقال آماده‌سازی، آماده‌شدن، تحویل و لغو با وضعیت سفارش در یک تراکنش هماهنگ است.
- [x] فروش، رزرو موجودی، fulfillment، لغو و مرجوعی جزئی/کامل Apparel و Pet Shop.
- [x] Bakery: سفارش سفارشی، Recipe صریح، Production Batch، مصرف مواد و ثبت خروجی تولید.
- [x] Florist: Material Plan صریح، مصرف اتمیک per-order و تحویل.
- [x] Laundry: پذیرش و برچسب‌گذاری اقلام، پردازش مرحله‌ای، کنترل کیفیت، Rework، مصرف per-item و تحویل قلم‌به‌قلم.
- [x] اتصال‌ها و تست‌های Integration موجود برای CRM، Staff، Resource/Booking، Inventory، Workflow و Notification در سناریوهای محصولات.
- [x] تست‌های Integration و Migration روی MySQL 8.0 و MariaDB 10.11 و تست PHP 8.1 Syntax/Policy در Commit `179bbf20caac3045639f54cd94d89faad3d69667`.

**Owner / Environment Gates — خارج از اختیار پیاده‌سازی خودکار:**
- [ ] قرارداد مالی: currency، tax، rounding، discount، invoice، payment، refund، settlement و commission. در حال حاضر Financial Engine و قرارداد مالی قابل اتکایی در این محدوده وجود ندارد؛ هیچ محاسبه مالی فرضی اضافه نشده است.
- [ ] تعیین تکلیف سفارش‌ها و منوهای تاریخی فاقد Product mapping. منوهای دارای سفارش تاریخی و سفارش‌های Legacy تا ارائه mapping معتبر به Product متصل نمی‌شوند.
- [ ] سیاست Laundry برای damaged/lost، تحویل جزئی، هزینه اصلاح و مسئولیت اقلام مفقود/آسیب‌دیده.
- [ ] سیاست ضایعات/دورریز و تعیین تکلیف خروجی تولید یا مواد مصرف‌شده در سفارش‌های لغوشده، جایی که اثر مالی/عملیاتی آن نیازمند تصمیم کسب‌وکار است.
- [ ] اعتبارسنجی ارسال واقعی Notification با Provider credentials و receiptهای محیط عملیاتی؛ تست‌های فعلی مسیر داخلی و Outbox را پوشش می‌دهند.
- [ ] تأیید سیاست‌های عملیاتی/مالی Booking در مواردی که به prepayment، cancellation fee یا timezone قراردادی وابسته‌اند.

**تصمیم اجرایی:** Scope مرحله 4.3 ثابت می‌ماند. نقص داخل همین Scope اصلاح می‌شود؛ قابلیت جدید به این مرحله اضافه نمی‌شود. تا بسته‌شدن Owner/Environment Gates، مرحله از نظر پیاده‌سازی فنی پیش رفته و CI سبز است، اما از نظر پذیرش نهایی «Complete» اعلام نمی‌شود.

## مرحله 4.4 — تکمیل محصولات رزرو، نوبت و ظرفیت

**محصولات:** سالن زیبایی، کلینیک، دامپزشکی، هتل، آژانس مسافرتی، آموزشگاه، تالار و تشریفات، عکاسی و آتلیه.

- [ ] سالن: خدمات، زمان، متخصص، شیفت، منابع، رزرو، لغو، تکمیل و کمیسیون را به Engineهای مشترک وصل کن.
- [ ] کلینیک: نوبت اداری، تقویم ارائه‌دهنده و منابع را تکمیل کن؛ اطلاعات درمانی ممنوع تا تصویب سیاست.
- [ ] دامپزشکی: نوبت اداری و منابع را تکمیل کن؛ پرونده درمانی/حیوان و اطلاعات حساس ممنوع تا تصویب سیاست.
- [ ] هتل: اتاق به‌عنوان Resource، بازه اقامت، ظرفیت، check-in/check-out، تغییر/لغو و وضعیت housekeeping.
- [ ] آژانس: Trip/Departure entity مستقل، ظرفیت، مسافر، رزرو، manifest و لغو؛ اتکا به trip_name متنی حذف شود.
- [ ] آموزشگاه: دوره، کلاس، مدرس، ظرفیت، ثبت‌نام، حضور و غیاب، جابه‌جایی و چرخه پرداخت/استرداد.
- [ ] تالار: فضای قابل رزرو، مدت رویداد، buffer، پکیج خدمات، منابع و قرارداد/پرداخت.
- [ ] عکاسی: جلسه، استودیو/تجهیزات، عکاس، پکیج، تحویل فایل و وضعیت سفارش.
- [ ] تمام محصولات: timezone، overlap، ظرفیت، هم‌زمانی و عدم حضور را تست کن.

**معیار خروج:** تمام رزروها به Resource/Staff/Customer واقعی متصل‌اند؛ قواعد ظرفیت و بازه زمانی در درخواست‌های هم‌زمان نقض نمی‌شوند.

## مرحله 4.5 — تکمیل محصولات خدمات، دارایی و عملیات میدانی

**محصولات:** باشگاه ورزشی، املاک، تعمیرگاه خودرو، کارواش، خدمات نظافت، شرکت خدماتی.

- [ ] باشگاه: عضویت، پلن زمانی، اعتبار/تمدید، ورود و خروج، کلاس/ظرفیت و مربی.
- [ ] املاک: ملک، مالک/ذی‌نفع، فایلینگ، بازدید، پیگیری سرنخ و قرارداد؛ دسترسی به اسناد کنترل‌شده باشد.
- [ ] تعمیرگاه: خودرو، پذیرش، عیب‌یابی، برآورد، تأیید مشتری، قطعات، تخصیص تکنسین، مراحل تعمیر و تحویل.
- [ ] کارواش: نوع سرویس، صف/نوبت، جایگاه، نیروی تخصیص‌یافته، شروع/پایان و تسویه.
- [ ] خدمات نظافت: سفارش، محل خدمت، تیم، زمان‌بندی، چک‌لیست، انجام کار و تأیید مشتری.
- [ ] شرکت خدماتی: کاتالوگ خدمت، درخواست، برآورد، تخصیص تیم/نیرو، مأموریت، تأیید انجام و تسویه.
- [ ] اتصال مصرف قطعه/مواد به Inventory و تخصیص نیرو به Staff/Resource.
- [ ] تست تغییر زمان، لغو، عدم حضور، اعزام مجدد، هزینه اضافی و تکمیل کار.

**معیار خروج:** عملیات از درخواست تا انجام و تسویه قابل پیگیری است و assignmentها فقط متن آزاد نیستند.

## مرحله 4.6 — اتصال سراسری محصولات به SaaS Core و Registry

- [ ] برای هر محصول، composition ماژول‌ها و required/recommended/optional را بازبینی کن.
- [ ] قابلیت‌های لازم را به Capability/Entitlement پایدار متصل کن.
- [ ] APIها را به ModuleAccess، Permission، Subscription و Product context متصل کن.
- [ ] محدودیت تعداد/سهمیه پلن‌ها را سمت Backend enforce کن؛ عددهای تجاری تا تأیید محصول فرضی باقی بمانند.
- [ ] وضعیت Product، Module و Subscription را مستقل نگه دار.
- [ ] فعال/غیرفعال‌سازی ماژول و تغییر پلن را بدون شکستن داده یا دورزدن مجوز تست کن.
- [ ] Branch context را در همه جریان‌های مربوط اعمال کن.
- [ ] برای هر Product قرارداد API و راهنمای راه‌اندازی/پیکربندی ارائه کن.
- [ ] هیچ محصول یا ماژولی را خودکار Published نکن.

**معیار خروج:** هیچ API عملیاتی خارج از زنجیره مجوز SaaS Core قابل استفاده نباشد؛ همه ۲۱ محصول از Registry و Entitlementها به‌درستی استفاده کنند.

## مرحله 4.7 — تست جامع، امنیت و پذیرش Backend

- [ ] تست‌های Unit/Integration/Contract برای Engineها و verticalها اجرا شوند.
- [ ] Tenant isolation، Product isolation و Branch isolation در تمام منابع داده تست شوند.
- [ ] تست‌های منفی Permission، Entitlement، Subscription، ModuleAccess و CSRF اجرا شوند.
- [ ] concurrency برای رزرو، موجودی، ثبت پرداخت و عملیات idempotent بررسی شود.
- [ ] تست migration از دیتابیس disposable و بررسی resume/retry انجام شود.
- [ ] canonical schema با migrationها و seedها تطبیق داده شود.
- [ ] تست‌های منفی IDOR، دسترسی فایل، ورودی نامعتبر و mass assignment اضافه شوند.
- [ ] logging و audit برای عملیات حساس بررسی شوند؛ داده حساس در log افشا نشود.
- [ ] CI نهایی روی HEAD نهایی شاخه، با MySQL 8 و MariaDB 10.11 سبز باشد.
- [ ] Browser E2E و تست تجربه داشبورد به بعد از اجرای Dashboard Engine موکول شود؛ این مورد مانع پذیرش Backend نیست اما مانع ادعای آمادگی کامل محصول برای کاربر نهایی است.
- [ ] بازبینی امنیتی مستقل و تست Backup/Restore در فاز شش باقی می‌مانند.
- [ ] گزارش پذیرش جداگانه برای هر ۲۱ محصول با شواهد تست، محدودیت‌ها و Known Issues تهیه کن.

**معیار خروج فاز چهار:** هر ۲۱ محصول عملیات اصلی واقعی و قابل تست داشته باشند؛ Shared Engineهای لازم واقعاً در چند محصول استفاده شوند؛ همه مسیرها tenant/product/branch-aware و permission/entitlement-aware باشند؛ تست‌های حیاتی و CI نهایی موفق باشند؛ هیچ محصولی صرفاً CRUD یا تغییر وضعیت نمایشی نباشد.

---

## دروازه‌های تصمیم و مواردی که نیازمند تأیید مالک محصول‌اند

این موارد را با حدس پر نمی‌کنیم و تا دریافت تصمیم، فقط بخش‌های مستقل را پیش می‌بریم:

1. انتخاب دو یا چند محصول برای پذیرش عمیق و تست سناریوهای واقعی؛ پیشنهاد فنی اولیه: رستوران/کافه برای سفارش و موجودی، سالن یا هتل برای رزرو و Resource.
2. سیاست داده حساس Clinic/Veterinary: نوع داده مجاز، رضایت، دسترسی اضطراری، audit، retention و حذف.
3. قواعد مالی: واحد پول، مالیات، تخفیف، روش محاسبه commission، refund و ledger.
4. سیاست‌های عملیاتی هر صنف که اثر تجاری/حقوقی دارند؛ مانند لغو، جریمه، قرارداد و نگهداری اسناد.
5. اولویت تجاری محصولات و موج انتشار؛ موج‌بندی فنی این سند به‌تنهایی اثبات تقاضای بازار نیست.

## ترتیب وابستگی خلاصه

```text
4.1 Contracts & Capability Matrix
                |
                v
4.2 Shared Engines
    Inventory / Resource / Booking
    Customer / Staff / Financial
    Notification / Document / Workflow / Reporting
                |
                v
4.3 Commerce & Production Verticals
                |
                v
4.4 Booking & Capacity Verticals
                |
                v
4.5 Service & Field-operation Verticals
                |
                v
4.6 SaaS Core / Registry / Entitlement Integration
                |
                v
4.7 Backend QA, Security & Acceptance
                |
                v
Backend Readiness Review for all 21 Products
                |
                v
[Separate product decision] Dashboard Engine (Phase 2)
```

ترتیب بعضی کارها می‌تواند موازی شود، اما اتصال هر محصول به Engine باید بعد از تثبیت قرارداد و تست همان Engine انجام شود. Dashboard Engine تا عبور از دروازه آمادگی Backend شروع نمی‌شود.

## روش به‌روزرسانی وضعیت

برای هر تسک از یکی از وضعیت‌های زیر استفاده کن:

- `Not Started`: شروع نشده.
- `In Progress`: در حال پیاده‌سازی.
- `Blocked`: وابسته به تصمیم یا مانع مشخص.
- `In Review`: پیاده‌سازی شده و منتظر تست/بازبینی.
- `Accepted`: معیار خروج با شواهد قابل بررسی پاس شده است.

در پایان هر مرحله، این چهار مورد ثبت شود: commit/PR، تست‌های اجراشده و نتیجه، محدودیت‌های باقی‌مانده، تصمیم‌های موردنیاز. درصد پیشرفت بدون شواهد معیار پذیرش ثبت نشود.

---

## قفل محدوده و دفتر نهایی خروج مرحله 4.2 — 2026-12-02

از این نقطه، محدوده مرحله 4.2 ثابت است. این دفتر، تجمیع موارد بازِ از قبل ثبت‌شده در همین مرحله است، نه افزودن قابلیت یا مرحله جدید. هیچ مورد تازه‌ای صرفاً به‌دلیل کشف زیرکار، به فهرست سطح‌بالا اضافه نمی‌شود؛ زیرکارها باید زیر یکی از ردیف‌های زیر قرار گیرند. موارد خارج از این فهرست به فاز بعد منتقل می‌شوند، مگر اینکه یک نقص امنیتی/فساد داده مانع پذیرش همین موارد باشد.

### کارهای فنی باقی‌مانده که بدون تصمیم دامنه‌ای مالک قابل انجام‌اند

1. **Inventory:** اتصال Production Batch به workflow سفارش‌های قنادی و مصرف مواد خشکشویی؛ تعیین قرارداد صریح مقدار برای گل‌فروشی پیش از اتصال (فیلد مقدار فعلی کافی/موجود نیست و مقدار حدس زده نمی‌شود). تکمیل workflow برگشت/مرجوعی end-to-end و تست stress چندکالا/چندانبار.
2. **Resource/Booking:** تکمیل consumer و backfill رزروهای Travel، Clinic/Veterinary، Event، Education و Photography؛ اتصال Resourceهای تخصصی خودرو، جایگاه تعمیر، دستگاه و فضای رویداد به workflowهای مربوط. Clinic/Veterinary فقط scheduling metadata غیرحساس.
3. **CRM:** اتصال صریح CRM به Order و Support و مسیرهای سند/فاکتور موجود؛ تکمیل تست‌های field-level permission و isolation. ادغام خودکار هویت در ردیف تصمیم‌محور باقی می‌ماند.
4. **Staff:** اتصال assignment به workflowهای عملیاتی تعمیر/مأموریت/سفارش و تکمیل dispatch چندشعبه‌ای و ظرفیت کاری.
5. **Notification:** consumer رویدادهای pilot باقی‌مانده، از جمله Kitchen Ticket و Education؛ ارسال واقعی و receipt فقط پس از فراهم‌شدن endpoint و credential محیط.
6. **Secure Document:** اجرای تست HTTP upload/download در runtime با PRIVATE_STORAGE_PATH خارج از web root و تکمیل کنترل‌های فنی اسکن فایل در صورت وجود scanner قابل اجرا؛ retention و purge در ردیف تصمیم‌محور می‌مانند.
7. **Workflow/Reporting:** تکمیل جداسازی state machine عمومی از قواعد vertical، اتصال consumerهای باقی‌مانده به Domain Event Outbox، read model گزارش، filter/pagination و تست صحت/ایزولیشن گزارش.
8. **آزمون پذیرش:** تست‌های طولانی‌مدت رقابت، سناریوهای چند کالا/انبار، تست منفی permission و isolation برای consumerهای تکمیل‌شده و پذیرش مستقل هر Engine.

### مواردی که بدون تصمیم یا تنظیم محیط مالک نباید حدس زده شوند

- **Financial/Invoice/Payment:** currency، tax، rounding، refund، ledger، reconciliation و commission.
- **Booking policy:** cancellation window، penalty، prepayment و قواعد وابسته.
- **Timezone:** timezone/DST، overnight و قواعد تقویمی.
- **CRM identity:** duplicate detection، merge و cross-product identity.
- **Staff commission:** مبنای سهم و رویداد مالی معتبر.
- **Document governance:** retention، physical purge و سیاست داده حساس Clinic/Veterinary.
- **Reporting semantics:** تعریف KPI اختصاصی محصول و timezone گزارش.
- **Runtime setup:** private storage path و دسترسی فایل، notification endpoint/credential و سرویس اسکن فایل.

### معیار ثابت بستن مرحله

- تمام ردیف‌های فنی بالا یا باید پیاده‌سازی و با تست معتبر پذیرفته شوند، یا اگر وابسته به محیط‌اند، با evidence روشن به‌عنوان Environment Blocked ثبت شوند؛ صرف وجود API/CRUD کافی نیست.
- موارد تصمیم‌محور باید با ADR صریحاً به‌عنوان Owner Blocked ثبت شوند و نباید با مقدار پیش‌فرض حدسی پیاده‌سازی شوند.
- CI سبز شرط لازم است، نه شرط کافی.
- PR #4 تا تأیید صریح مالک Merge نمی‌شود و هیچ Production migration/deploy انجام نمی‌شود.

**قاعده ضدگسترش:** از این پس وضعیت مرحله 4.2 فقط با تغییر وضعیت همین ردیف‌ها به‌روزرسانی می‌شود. مورد تازه خارج از این محدوده، وارد فاز بعد می‌شود؛ مگر نقص بحرانی امنیت/یکپارچگی داده که مانع پذیرش است.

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
