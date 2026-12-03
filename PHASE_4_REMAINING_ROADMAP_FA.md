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

**محدوده ثابت:** رستوران، کافه، پوشاک، پت‌شاپ، قنادی، گل‌فروشی و خشکشویی. این هشت مرحله، کل محدوده اجرایی هستند و قابلیت جدیدی به آن اضافه نمی‌شود.

### وضعیت اجرای هشت مرحله

- [x] **مرحله ۱ — Commerce Core و مالکیت Product:** هر Menu به SaaS Product متصل است؛ Order مالک SaaS Product خودش را نگه می‌دارد و `order_items.product_id` فقط شناسه کالای کاتالوگ است. ثبت‌نام Tenant صنعت را صریح ثبت می‌کند و منوی اولیه زیر Product همان صنعت ساخته می‌شود. انتساب Legacy فقط صریح و کنترل‌شده است. اعتبارسنجی اقلام، سبد ناقص، تعدادهای غیرمجاز، idempotency key و request hash، رد payload متفاوت با کلید یکسان، قفل ظرفیت میز و تست چهار درخواست هم‌زمان با یک کلید (یک سفارش و سه replay) پیاده شد.
- [x] **مرحله ۲ — Restaurant / Cafe:** چرخه سفارش، اصلاح اقلام در وضعیت مجاز، قفل اصلاح بعد از تأیید یا ورود به صف آشپزخانه، Kitchen Ticket، آماده‌سازی، آماده‌شدن، تحویل و لغو به‌صورت تراکنشی پیاده و تست شد. Recipe به Inventory وصل است؛ مصرف مواد در شروع آماده‌سازی اتمیک، retry-safe و دارای rollback در کمبود موجودی است. پس از ایجاد Ticket، تغییر مستقیم وضعیت Order مسدود و فقط از مسیر Ticket مجاز است؛ ایجاد Ticket و تغییر وضعیت روی قفل ردیف Order سریال می‌شوند. منو، سفارش، میز و Ticket در محدوده Tenant/Product/Branch کنترل می‌شوند.
- [x] **مرحله ۳ — Apparel / Pet Shop:** کاتالوگ Variant/SKU، اتصال موجودی به Inventory Ledger، جلوگیری از ویرایش مستقیم موجودی، snapshot قیمت، draft، رزرو در تأیید، مصرف رزرو در fulfillment، آزادسازی در لغو، مرجوعی جزئی/کامل و رد oversell یا مرجوعی بیش از مقدار تحویل‌شده پیاده و تست شد.
- [x] **مرحله ۴ — Bakery:** سفارش سفارشی و زمان تحویل، Recipe صریح، Production Batch، مصرف اتمیک مواد، ثبت خروجی تولید و immutable شدن Recipe/مقادیر بعد از شروع تولید پیاده و تست شد. سیاست طبقه‌بندی ضایعات یا لغو پس از مصرف، در Owner Gate باقی است.
- [x] **مرحله ۵ — Florist:** سفارش سفارشی، Material Plan مختص هر سفارش، مقادیر صریح در واحد پایه، مصرف اتمیک و یکتا هنگام شروع آماده‌سازی، rollback در shortage، audit و تحویل پیاده و تست شد. هیچ مقدار مصرف یا عمر مفید کالای فاسدشدنی حدس زده نمی‌شود.
- [x] **مرحله ۶ — Laundry:** پذیرش هر قلم، Label یکتا، نوع/رنگ، مراحل sorting/washing/drying/ironing، کنترل کیفیت، rework، Material Plan با مبنای per-item، مصرف یک‌باره و تحویل قلم‌به‌قلم پیاده و تست شد. سیاست damaged/lost و partial delivery همچنان نیازمند تصمیم مالک است.
- [x] **مرحله ۷ — اتصال Shared Engines:** اتصال و تست‌های محدوده‌ای Inventory، Production، Customer/CRM، Staff، Resource/Booking، Notification Outbox، Workflow/Event Outbox، Reporting، Authorization و Tenant/Product/Branch Isolation انجام شد. موتور موازی برای این قابلیت‌ها ساخته نشد.
- [x] **مرحله ۸ — پذیرش فنی:** تست‌های Integration عمودی، تست‌های منفی، rollback، idempotency، ledger reconciliation، migration replay و canonical schema در ماتریس PHP 8.1، MySQL 8.0 و MariaDB 10.11 اجرا شدند. Migrationهای 026 و 027 به ترتیب مالکیت Product و idempotency سفارش را اضافه می‌کنند؛ داده Legacy بدون mapping دست‌کاری نمی‌شود.

### تغییرات فنی شاخص

- Migration `026_product_owned_menus_orders.sql`: مالکیت صریح Menu و Order با حفظ NULL برای داده‌های Legacy.
- Migration `027_order_idempotency.sql`: کلید یکتای idempotency در محدوده Tenant/Product و request hash برای جلوگیری از ثبت تکراری یا replay با payload متفاوت.
- ثبت‌نام Tenant، منوی اولیه Product-owned می‌سازد؛ ساخت منوی بدون مالک Product از مسیر مدل حذف شده است.
- رابط عمومی منو، کلید idempotency را در برابر retry نگه می‌دارد و در صورت تغییر سبد/مشخصات سفارش، کلید جدید می‌سازد.
- Workflowهای CI، تعداد migrationها را با فایل‌های واقعی مخزن تطبیق می‌دهند؛ پاک‌سازی تست replay نیز ایندکس و ستون‌های وابسته را قبل از حذف Product FK برمی‌دارد.

### Owner / Environment Gates — مواردی که عمداً حدس زده نمی‌شوند

- [ ] **قرارداد مالی:** currency، tax، rounding، discount، invoice، payment، refund، settlement و commission. تا تأیید قرارداد و اتصال Financial Engine، ثبت سفارش و snapshot قیمت به‌معنی تسویه مالی نیست.
- [ ] **Legacy mapping:** نگاشت معتبر Menu/Order تاریخی به SaaS Product. هیچ mapping خودکاری انجام نمی‌شود.
- [ ] **Laundry policy:** مسئولیت damaged/lost، تحویل جزئی، هزینه rework و نحوه بستن سفارش دارای قلم مفقود یا آسیب‌دیده.
- [ ] **Waste policy:** طبقه‌بندی ضایعات و تعیین تکلیف مواد مصرف‌شده یا خروجی تولید در سفارش لغوشده، در مواردی که اثر عملیاتی/مالی دارد.
- [ ] **Production notifications:** اعتبارسنجی ارسال واقعی با credentialهای Provider و receiptهای محیط عملیاتی؛ تست فعلی Outbox و adapter داخلی را پوشش می‌دهد.
- [ ] **Booking/time policy:** timezone/DST و قواعد prepayment، cancellation fee یا جریمه فقط پس از تأیید سیاست کسب‌وکار قابل تکمیل‌اند.
- [ ] **Legacy inventory backfill:** برای داده‌های قدیمی، unit map معتبر و تأیید اپراتور لازم است.

### وضعیت پذیرش مرحله

**پیاده‌سازی فنی هشت مرحله در محدوده قابل انجام بدون تصمیم مالک تکمیل شده است.** این عبارت به‌معنی تأیید عملیاتی/مالی نهایی نیست. تا بسته‌شدن Owner/Environment Gates، وضعیت مرحله 4.3 برابر **Ready for Owner Acceptance** است، نه Complete. Scope Freeze پابرجاست: نقص داخل همین محدوده اصلاح می‌شود؛ قابلیت تازه به مرحله اضافه نمی‌شود.

**Pull Requests:**
- پیاده‌سازی مرحله 4.3: https://github.com/amir-jafari888/digital-menu/pull/6
- اصلاح مستقل CI برای شمارش پویا migrationها: https://github.com/amir-jafari888/digital-menu/pull/7

## مرحله 4.4 — تکمیل محصولات رزرو، نوبت و ظرفیت

**محصولات:** سالن زیبایی، کلینیک، دامپزشکی، هتل، آژانس مسافرتی، آموزشگاه، تالار و تشریفات، عکاسی و آتلیه.

**وضعیت:** In Review — برش‌های فنی مستقل پیاده‌سازی شده‌اند؛ پذیرش نهایی به CI روی HEAD نهایی و بستن/ثبت صریح Owner و Environment Gateها وابسته است.

- [x] سالن: کاتالوگ خدمات و مدت، Staff Workforce profile، شیفت و Availability مشترک، تخصیص Resource، رزرو، تغییر زمان اتمیک، لغو، تکمیل، no-show و ثبت snapshot کمیسیون.
- [ ] سالن: اتصال تسویه کمیسیون به Financial Engine؛ فرمول/مبنای مالی و settlement تا تصویب قرارداد مالی نهایی نمی‌شود.
- [x] کلینیک: کاتالوگ خدمت و مدت، نوبت اداری، Staff provider و skill، تقویم/Availability، CRM customer، Resource booking، overlap، reschedule، cancel و no-show؛ بدون پرونده درمانی.
- [x] دامپزشکی: کاتالوگ خدمت و مدت، نوبت اداری، Staff provider و skill، تقویم/Availability، CRM customer، Resource booking، overlap، reschedule، cancel و no-show؛ بدون پرونده درمانی حیوان.
- [x] هتل: اتاق به‌عنوان Resource با پروفایل و ظرفیت، بازه اقامت، رزرو، overlap، check-in/check-out، reschedule، cancel/no-show و چرخه housekeeping.
- [ ] هتل: پیش‌پرداخت، جریمه، refund و قواعد لغو وابسته به سیاست مالک/قرارداد مالی.
- [x] آژانس: Trip/Departure مستقل، Resource ظرفیت، رزرو مسافر idempotent، جلوگیری از oversell، manifest، cancel/release، lifecycle و تغییر زمان Departure؛ legacy text rows بدون mapping حدسی باقی می‌مانند.
- [x] آموزشگاه: Course، Class، Instructor و Classroom Resource، ظرفیت، enrollment، attendance، انتقال کلاس، lifecycle و رزرو مشترک.
- [ ] آموزشگاه: پرداخت، refund و تسویه تا تصویب قرارداد مالی.
- [x] تالار: فضای قابل رزرو، مدت رویداد، buffer، پکیج خدمات، چند Resource، ظرفیت مهمان، رزرو و تغییر زمان.
- [ ] تالار: قرارداد، مسئولیت، جریمه و پرداخت تا تصویب سیاست حقوقی/مالی.
- [x] عکاسی: Session، Studio/Equipment و Photographer Resource، پکیج و مدت، CRM customer، رزرو و تغییر زمان؛ اتصال به Secure Document Engine برای اسناد.
- [ ] عکاسی: workflow تحویل فایل و retention/deletion اختصاصی تا تصویب سیاست حریم خصوصی و نگهداری فایل.
- [x] تست overlap و ظرفیت، رقابت چند اتصال مستقل برای رزرو و آخرین صندلی Departure، idempotency، reschedule و همگام‌سازی no-show با Booking مشترک برای verticalهای دارای این وضعیت.
- [ ] timezone/DST، overnight و بازه‌های چندروزه تا تصویب قرارداد زمانی کسب‌وکار؛ رفتار نامشخص عمداً به‌صورت حدسی فعال نمی‌شود.

**معیار خروج:** تمام رزروهای پیاده‌سازی‌شده به Resource/Staff/Customer واقعی متصل‌اند؛ قواعد ظرفیت و بازه زمانی در درخواست‌های هم‌زمان نقض نمی‌شوند؛ CI نهایی MySQL 8.0 و MariaDB 10.11 سبز است؛ Owner/Environment Gateها شفاف و بدون مقدار پیش‌فرض حدسی باقی می‌مانند.

## مرحله 4.5 — تکمیل محصولات خدمات، دارایی و عملیات میدانی

**وضعیت:** In Progress — مدل‌های دامنه‌ای typed، اتصال چند جریان زمان‌بندی‌شده به Resource/Booking، عضویت و حضور باشگاه، جریان‌های اصلی شش محصول و تست‌های متمرکز اضافه شده‌اند. پذیرش نهایی وابسته به CI روی HEAD نهایی و بستن تست‌های سراسری/موارد مالک‌محور است.

**گزارش پیاده‌سازی:** [گزارش مرحله 4.5](docs/PHASE_4_5_FIELD_OPERATIONS_IMPLEMENTATION.md)

**محصولات:** باشگاه ورزشی، املاک، تعمیرگاه خودرو، کارواش، خدمات نظافت، شرکت خدماتی.

### باشگاه
- [x] کاتالوگ پلن عضویت با مدت و سقف جلسات؛ اتصال عضویت به پلن و اعتبارسنجی تاریخ/سهمیه.
- [x] ورود و خروج عضو، جلوگیری از ثبت تکراری و مصرف اتمیک سهمیه.
- [x] کلاس و جلسه، مربی/اتاق Resource، ظرفیت و رزرو مشترک.
- [x] ثبت‌نام عضو، جلوگیری از ظرفیت مازاد، آزادسازی ظرفیت و لغو آبشاری جلسه.
- [x] تمدید عضویت با انتخاب پلن فعال، تاریخ شروع صریح، محاسبه پایان دوره، reset سهمیه و Audit.
- [ ] سیاست‌های انجماد/انتقال اعتبار؛ تا تعیین قواعد تجاری مالک فعال نمی‌شود.

### املاک
- [x] مالک، شریک، ذی‌نفع و نماینده به‌صورت رابطه typed متصل به ملک.
- [x] Lead pipeline با نوع درخواست و محدوده بودجه.
- [x] بازدید متصل به Lead و Staff، زمان‌بندی Resource/Booking و همگام‌سازی no-show.
- [x] رکورد metadata قرارداد و ارجاع کنترل‌شده به Secure Document.
- [ ] بندهای قرارداد، امضا و تأیید حقوقی؛ تا تصویب سیاست مالک غیرفعال می‌ماند.

### تعمیرگاه
- [x] هویت خودرو و رکورد عیب‌یابی ساختاریافته.
- [x] برآورد اجرت/قطعات با واحد minor و currency صریح؛ چرخه ارسال/تأیید/رد داخلی.
- [x] ثبت هزینه اضافی به‌صورت یادداشت عملیاتی بدون ثبت پرداخت.
- [x] مصرف قطعه از Inventory با برنامه مواد صریح و تراکنش اتمیک.
- [ ] تأیید مشتری با هویت/امضای مشتری و اتصال تسویه مالی؛ نیازمند سیاست و قرارداد مالی.

### کارواش
- [x] کاتالوگ سرویس با مدت و قیمت/ارز صریح.
- [x] جایگاه متصل به Resource واقعی.
- [x] تخصیص جایگاه و اپراتور با رزرو مشترک؛ همگام‌سازی lifecycle صف و Booking.
- [x] برنامه مواد/مصرف اختیاری متصل به Inventory.
- [ ] تسویه و قواعد مالی/مالیاتی تا تصویب مالک.

### خدمات نظافت
- [x] قالب چک‌لیست با کلیدهای پایدار و اجرای دقیقاً منطبق با قالب.
- [x] ثبت انجام آیتم‌ها، جلوگیری از Submit ناقص و تأیید عملیاتی داخلی.
- [x] اتصال اجرا به درخواست نظافت و Staff؛ مصرف مواد اختیاری از Inventory.
- [ ] تأیید مشتری با احراز هویت مشتری و سیاست اختلاف/اعتراض؛ نیازمند تصمیم محصول.

### شرکت خدماتی
- [x] کاتالوگ خدمت و برآورد با ارز و واحد minor صریح.
- [x] مأموریت متصل به Work Order، کاتالوگ فعال و Staff واقعی.
- [x] رزرو Resource نیروها، reschedule از مسیر Booking مشترک و الزام یادداشت تکمیل.
- [x] ثبت هزینه اضافی و مصرف مواد اختیاری بدون اختراع قواعد تسویه.
- [ ] تأیید مشتری و تسویه مالی؛ نیازمند قرارداد/سیاست مالک.

### اتصال و پذیرش مشترک
- [x] مدل typed مشترک با allow-list سمت سرور، Tenant/Product/Branch scoping و Audit.
- [x] APIهای list/create/update/transition با Authentication، CSRF و Permission/ModuleAccess.
- [x] migration 030 و canonical schema با کنترل replay.
- [x] تست‌های متمرکز برای ظرفیت کلاس، رقابت چهار درخواست برای آخرین ظرفیت کلاس و جایگاه کارواش، membership plan/renewal، no-show، reschedule، تخصیص مجدد نیروی مأموریت، estimate، checklist، صف کارواش و ایزوله‌سازی.
- [ ] تست stress/concurrency کامل برای همه شش محصول و همه مسیرهای reschedule/cancel/reassign.
- [ ] CI نهایی PHP 8.1، MySQL 8.0 و MariaDB 10.11 روی HEAD نهایی.

**معیار خروج:** عملیات هر شش محصول از درخواست تا اجرا و وضعیت نهایی قابل ردیابی باشد؛ Staff/Resource/Booking/Inventory واقعی در جریان‌های مربوط استفاده شوند؛ همه مسیرها tenant/product/branch-aware و permission-aware باشند؛ تست‌های حیاتی و CI نهایی موفق باشند.

## مرحله 4.6 — اتصال سراسری محصولات به SaaS Core و Registry

**وضعیت:** In Progress — پیاده‌سازی مستقل انجام شده؛ Owner gates و پذیرش نهایی هنوز باز هستند.

گزارش‌ها:
- [گزارش یکپارچه SaaS Core و Registry](docs/PHASE_4_6_SAAS_CORE_PRODUCT_INTEGRATION.md)
- [ماتریس مجوز API](docs/PHASE_4_6_API_AUTHORIZATION_MATRIX.md)
- [قرارداد سهمیه پلن](docs/PHASE_4_6_QUOTA_CONTRACT.md)
- [راهنمای راه‌اندازی ۲۱ محصول](docs/PHASE_4_6_PRODUCT_SETUP_GUIDE.md)

- [x] ممیزی Composition و ماژول‌های Required برای تمام ۲۱ محصول؛ سرویس Audit فقط‌خواندنی و تست Integration اضافه شد.
- [x] ممیزی اتصال Capability به Provider Module و Entitlement reference؛ Migration 031 هر Capability با وضعیت available و بدون Provider منتشرشده را به planned برمی‌گرداند.
- [ ] تکمیل تصمیم تجاری اینکه کدام Capabilityها در هر Plan پولی/محدود باشند؛ کلیدهای نامشخص به‌صورت فرضی ساخته یا قیمت‌گذاری نمی‌شوند.
- [x] افزودن ProductAccessService به resolver مرکزی تمام ۱۶۵ Route محصول‌محور؛ کنترل Tenant/Product/Branch، انتشار Product/Industry/Module، Composition و Subscription.
- [x] حفظ کنترل ModuleAccess و Permission در لایه سرویس؛ Product gate جایگزین مجوز عملیاتی نیست.
- [x] ثبت ۱۰ کلید quota عددی بدون مقدار پیش‌فرض؛ enforce اتمیک برای Customer، Staff، Resource، Booking، Document، Inventory Item، Notification ماهانه و Industry Record.
- [ ] enforce سهمیه Branch و Membership پس از تعیین مدل قرارداد Tenant-wide؛ Subscription فعلی Product-scoped است.
- [x] جلوگیری از انتشار Plan پیش از انتشار Product/Industry/Module و جلوگیری از جایگزینی خودکار Subscription فعال.
- [ ] تعیین سیاست تجاری تغییر Plan، proration، downgrade، refund و تمدید؛ رفتار مالی حدس زده نمی‌شود.
- [x] کنترل Branch membership و Product context در مرز API مشترک؛ ممیزی کامل تمام Queryها و منابع داده در 4.7 ادامه دارد.
- [x] مستندات API Authorization، Quota Contract و Setup Guide برای ۲۱ محصول ثبت شد.
- [x] هیچ Product، Industry، Module یا Plan به‌صورت خودکار Published نشده است.
- [x] اجرای CI نهایی روی HEAD `8e7eadac5100cd624367e0a7c3468311d8012869`؛ PHP 8.1، MySQL 8.0 و MariaDB 10.11 همگی موفق شدند (Run `47158062559`).

**معیار خروج:** تمام ۲۱ Composition معتبر باشند؛ Routeهای محصول‌محور از Product/Subscription gate عبور کنند؛ Module/Permission در سرویس enforce شود؛ سهمیه‌های پشتیبانی‌شده اتمیک باشند؛ اسناد با رفتار واقعی هم‌راستا باشند؛ و تمام CIهای آخرین HEAD موفق شوند.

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
