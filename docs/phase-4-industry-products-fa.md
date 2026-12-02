# فاز چهار — محصولات عملیاتی صنفی منوچی

- شاخه: \`phase-4/industry-products\`
- PR: [#4](https://github.com/amir-jafari888/digital-menu/pull/4)
- وضعیت: در حال پیاده‌سازی و بازبینی
- پیش‌نیاز کد: شاخه فاز سه
- فاز دو: طبق تصمیم مالک محصول Skip است؛ Dashboard UI در این PR ساخته نمی‌شود.

## ۱. راهبرد اجرا

فاز چهار قرار نیست ۲۱ کپی از یک نرم‌افزار بسازد. هر محصول از SaaS Core، Industry Registry، Module Access و ماژول‌های مشترک استفاده می‌کند و فقط قواعد دامنه‌ای واقعاً متفاوت را در ماژول تخصصی نگه می‌دارد.

به علت Skip بودن فاز دو، این تحویل API-first است:
- مدل داده، قواعد دامنه، سرویس‌ها، API، مجوزها، Entitlement و تست یکپارچگی ساخته می‌شوند.
- Manifest فقط metadata است و کد اجرایی از DB بارگذاری نمی‌شود.
- صفحات و Dashboard نهایی تا اجرای Dashboard Engine به تعویق می‌افتند.
- Product و Moduleها در وضعیت توسعه می‌مانند؛ انتشار تجاری یا فعال‌سازی عمومی انجام نمی‌شود.

## ۲. محدوده پایلوت این برش

### رستوران
- استفاده از سفارش‌ها، منو، میز و کاتالوگ موجود.
- مدیریت میزهای شعبه‌ای با QR token تصادفی، فعال/غیرفعال‌سازی و یکتایی نام میز در هر شعبه.
- صف آشپزخانه با Station، اولویت و وضعیت مستقل.
- گردش وضعیت: queued → preparing → ready → served؛ لغو فقط در مراحل مجاز.
- جلوگیری از ثبت Ticket تکراری برای یک سفارش در همان Tenant/Product.
- ثبت تاریخچه انتقال وضعیت و Audit.
- سفارش و Ticket دارای branch scope صریح هستند؛ داده‌های قدیمی با branch_id=0 حفظ می‌شوند.

### کافه
- استفاده از منو و سفارش موجود.
- استفاده از همان Hospitality Kitchen workflow با مجوز و ماژول Cafe مستقل.
- اتصال به Inventory Ledger مشترک.
- capabilityهای مربوط به رسپی/مصرف خودکار مواد اولیه تا زمان پیاده‌سازی Recipe Engine در وضعیت planned باقی می‌مانند.

### سالن زیبایی
- تعریف خدمت با کد، مدت و قیمت.
- تعریف متخصص با امکان اتصال اختیاری به عضو Tenant و نرخ کمیسیون.
- رزرو نوبت با ثبت Snapshot قیمت و نرخ کمیسیون.
- جلوگیری از تداخل زمان متخصص با قفل تراکنشی ردیف Staff و بررسی بازه زمانی.
- گردش وضعیت: pending → confirmed → completed/canceled/no_show.
- ایجاد رکورد کمیسیون فقط هنگام تکمیل نوبت؛ Unique appointment مانع محاسبه تکراری می‌شود.
- خدمات، متخصصان، نوبت‌ها و کمیسیون‌ها Tenant/Product/Branch scoped هستند.

### آموزشگاه
- پرونده هنرجو/دانش‌آموز و شناسه اختیاری.
- تعریف دوره و چرخه draft/published/archived.
- تعریف کلاس با بازه زمانی، مدرس متنی و ظرفیت.
- ثبت‌نام با قفل ردیف کلاس و کنترل ظرفیت درون تراکنش.
- حضور و غیاب با وضعیت present/absent/late/excused و کلید یکتای کلاس/هنرجو/جلسه.
- جلوگیری از آرشیو دوره‌ای که کلاس فعال دارد.
- داده هنرجو، کلاس، ثبت‌نام و حضور و غیاب به Tenant/Product و در موارد لازم Branch محدود است.

## ۳. ماژول مشترک موجودی

ماژول \`inventory-ledger\` برای استفاده تدریجی در رستوران، کافه و صنف‌های دارای موجودی طراحی شده است:
- SKU یکتا در محدوده Tenant/Product/Branch.
- واحدهای استاندارد مانند unit، kg، g، liter، ml، pack و box.
- دفتر حرکت موجودی با انواع purchase، sale، consumption، return و adjustment.
- مانده موجودی در همان تراکنش به‌روزرسانی می‌شود.
- قفل ردیف کالا از race condition در برداشت هم‌زمان جلوگیری می‌کند.
- موجودی منفی رد می‌شود.
- هر حرکت دارای عامل، زمان، نوع، مقدار، مرجع و Audit است.
- موجودی و دفتر حرکت از Tenant/Product/Branch خارج نمی‌شوند.

هزینه واحد در این نسخه آخرین هزینه ثبت‌شده است، نه میانگین موزون حسابداری. محاسبات بهای تمام‌شده و حسابداری انبار باید در برش مالی جداگانه طراحی شوند.

## ۴. دیتابیس و Migration

Migration افزایشی:
- \`database/migrations/003_industry_products.sql\`

جداول جدید:
- \`inventory_items\`
- \`inventory_movements\`
- \`hospitality_kitchen_tickets\`
- \`hospitality_kitchen_ticket_events\`
- \`salon_services\`
- \`salon_staff\`
- \`salon_appointments\`
- \`salon_commissions\`
- \`education_students\`
- \`education_courses\`
- \`education_classes\`
- \`education_enrollments\`
- \`education_attendance\`

ستون branch_id به جدول‌های legacy \`orders\` و \`dining_tables\` اضافه می‌شود؛ داده‌های قبلی مقدار صفر می‌گیرند و حذف/بازنویسی نمی‌شوند. کمیسیون سالن نیز branch scope مستقل دارد.

\`database.sql\` به‌عنوان Schema کامل نصب تازه با همین ساختار و Seedهای ماژول همگام شده است. این فایل همچنان شامل DROP/recreate است و نباید روی دیتابیس دارای داده واقعی Import شود.

## ۵. Module Registry و Entitlement

ماژول‌های ثبت‌شده:
- \`inventory-ledger\`
- \`restaurant-operations\`
- \`cafe-operations\`
- \`salon-operations\`
- \`education-operations\`

ماژول‌ها با Manifest نسخه‌دار، permissionهای صریح، entitlementهای boolean و capabilityهای متناظر ثبت شده‌اند. کاتالوگ ۲۱ صنف حفظ می‌شود؛ در این برش فقط قابلیت‌هایی که کد و تست واقعی دارند از planned به available تغییر می‌کنند.

چهار Product پایلوت و ماژول‌هایشان در وضعیت development باقی می‌مانند. Plan/Subscription واقعی و قیمت‌گذاری تجاری برای عرضه عمومی در این فاز انجام نمی‌شود.

## ۶. APIهای عملیاتی

تمام مسیرها زیر \`/api/index.php\` هستند. Product ID در مسیر صریح است و Branch ID از query یا body دریافت می‌شود.

### Inventory
- \`GET /tenant/products/{productId}/inventory/items\`
- \`POST /tenant/products/{productId}/inventory/items\`
- \`GET /tenant/products/{productId}/inventory/items/{itemId}/movements\`
- \`POST /tenant/products/{productId}/inventory/items/{itemId}/movements\`

### Restaurant / Cafe kitchen
- \`GET /tenant/products/{productId}/kitchen/tickets\`
- \`POST /tenant/products/{productId}/kitchen/orders/{orderId}/ticket\`
- \`POST /tenant/products/{productId}/kitchen/tickets/{ticketId}/transition\`
- \`GET /tenant/products/{productId}/kitchen/tickets/{ticketId}/events\`

### Salon
- \`GET|POST /tenant/products/{productId}/salon/services\`
- \`GET|POST /tenant/products/{productId}/salon/staff\`
- \`GET|POST /tenant/products/{productId}/salon/appointments\`
- \`POST /tenant/products/{productId}/salon/appointments/{appointmentId}/transition\`
- \`GET /tenant/products/{productId}/salon/commissions\`

### Education
- \`GET|POST /tenant/products/{productId}/education/students\`
- \`GET|POST /tenant/products/{productId}/education/courses\`
- \`POST /tenant/products/{productId}/education/courses/{courseId}/status\`
- \`GET|POST /tenant/products/{productId}/education/classes\`
- \`POST /tenant/products/{productId}/education/classes/{classId}/enrollments\`
- \`GET|POST /tenant/products/{productId}/education/classes/{classId}/attendance\`

تمام عملیات نوشتنی نیازمند Auth و CSRF هستند. هر عملیات قبل از اجرا ModuleAccess، اشتراک فعال همان Product، Entitlement و Permission را در Backend ارزیابی می‌کند. TenantContext مالکیت Tenant و Scope شعبه را اعتبارسنجی می‌کند.

## ۷. تست‌های اضافه‌شده

\`tests/Integration/IndustryProductsIntegrationTest.php\` سناریوهای زیر را پوشش می‌دهد:
- انتشار کنترل‌شده Industry/Module/Product و ایجاد اشتراک آزمایشی.
- مانده دفتر موجودی، جلوگیری از موجودی منفی و جلوگیری از دسترسی بین Tenantها.
- جداسازی موجودی شعب.
- Idempotency ایجاد Kitchen Ticket و State Machine.
- استفاده از Hospitality workflow در هر دو Product رستوران و کافه.
- جلوگیری از تداخل نوبت متخصص سالن.
- ایجاد کمیسیون فقط یک بار و جداسازی کمیسیون شعب.
- کنترل ظرفیت کلاس و ثبت حضور و غیاب.

Workflow اختصاصی \`.github/workflows/phase-4-products.yml\` برای PHP 8.1، MySQL 8 و MariaDB 10.11، اجرای Migration، تست یکپارچگی و نصب دوباره Schema canonical در نظر گرفته شده است.

## ۸. مرزهای صریح و کارهای بعدی

این برش به معنی تکمیل تمام ۲۱ SaaS نیست. محصولات ۱۷ صنف دیگر در Registry موجودند و زیرساختشان از Module Architecture استفاده می‌کند، اما گردش‌کارهای عملیاتی آن‌ها هنوز ساخته نشده‌اند.

موارد خارج از این برش:
1. Dashboard Engine و صفحات نهایی مدیریتی؛ وابسته به تصمیم جداگانه درباره اجرای فاز دو.
2. Recipe Engine کافه و کسر خودکار مواد اولیه از سفارش.
3. حسابداری، تسویه، مالیات، دفتر کل و میانگین موزون بهای موجودی.
4. مدیریت شیفت/مرخصی/دسترسی پرسنل سالن و سیاست لغو/بیعانه نوبت.
5. ترم، جلسات تکرارشونده، آزمون، نمره، شهریه اقساطی و کارنامه آموزشگاه.
6. Browser E2E، بازبینی امنیتی مستقل و پذیرش محصول توسط کاربر.
7. پلن‌های تجاری نهایی و انتشار عمومی.

هیچ Migration روی دیتابیس واقعی اجرا نشده و هیچ PR بدون اجازه مالک محصول Merge نمی‌شود.


## اصلاحات تکمیلی اعتبارسنجی رزرو

در ادامه برش اولیه ۱۷ صنف، کنترل‌های زیر در `IndustryVerticalService` اضافه شده‌اند:

- آژانس مسافرتی: ظرفیت به‌صورت تجمیعی برای رزروهای یک سفر با نام و زمان حرکت یکسان کنترل می‌شود؛ ظرفیت تعریف‌شده در رزروهای همان سفر باید یکسان باشد.
- هتل: بازه اقامت هم‌پوشان برای یک room_code در همان Tenant/Product/Branch رد می‌شود.
- کلینیک و دامپزشکی: نوبت‌های هم‌پوشان برای یک provider_name در همان محدوده رد می‌شوند.
- تالار: هنگام انتقال درخواست به reserved/confirmed، رزرو تکراری همان فضا در همان زمان رد می‌شود.
- برای جلوگیری از race بین ایجاد/تأیید رزروها، عملیات مربوط به این کنترل‌ها فعلاً ردیف Product را قفل می‌کند. این روش correctness را در این برش حفظ می‌کند اما coarse است؛ جایگزین Resource/Availability Engine با قفل مستقل هر منبع نیست.

تست‌های Integration منفی برای ظرفیت تجمیعی سفر، تداخل اتاق هتل، نوبت ارائه‌دهنده و رزرو فضای تالار اضافه شده‌اند. همچنین تداخل رزرو نیروی سراسری سالن بین شعب مختلف اصلاح و تست شده است.

جزئیات ممیزی موتورهای مشترک و محدودیت‌های باقی‌مانده در `docs/phase-4-shared-engine-audit-fa.md` ثبت شده‌اند. این اصلاحات هنوز به معنی تکمیل رزرو منابع، شیفت، مدت رویداد، یا پذیرش کامل محصولات نیستند.

## ۹. برش عملیاتی ۱۷ صنف باقی‌مانده

قرارداد کامل فیلدهای الزامی/اختیاری، State Machine و خطاهای این API در `docs/phase-4-vertical-api-contract-fa.md` ثبت شده است.

Migration افزایشی 004_industry_verticals.sql، سرویس IndustryVerticalService و APIهای زیر اضافه شده‌اند:

- GET /tenant/products/{productId}/industry-workflow
- POST /tenant/products/{productId}/industry-workflow
- POST /tenant/products/{productId}/industry-workflow/{recordId}/transition

این API بر اساس صنف Product، جدول دامنه‌ای ثابت و State Machine همان صنف را انتخاب می‌کند. نام جدول و ستون‌ها از ورودی کاربر ساخته نمی‌شوند؛ تمام مقادیر bind می‌شوند. هر عملیات به Tenant/Product/Branch محدود و پشت ModuleAccess، Entitlement، Permission، Auth و CSRF قرار دارد. ایجاد و تغییر وضعیت نیز Audit Event ثبت می‌کند.

| صنف | جریان عملیاتی اولیه |
|---|---|
| باشگاه | عضویت، تاریخ اعتبار و سقف/مصرف جلسه |
| پوشاک | تنوع کالا، SKU، سایز/رنگ و موجودی |
| املاک | فایل ملک و چرخه انتشار/رزرو/فروش/اجاره |
| آژانس مسافرتی | رزرو سفر و کنترل ظرفیت همان رزرو |
| هتل | رزرو اتاق و گردش ورود/خروج |
| تعمیرگاه | دستورکار از پذیرش تا تحویل خودرو |
| کارواش | صف شست‌وشو تا کنترل کیفیت و تکمیل |
| پت‌شاپ | کاتالوگ کالا و موجودی |
| کلینیک | زمان‌بندی اداری نوبت و ارائه‌دهنده |
| دامپزشکی | زمان‌بندی اداری نوبت و ارائه‌دهنده |
| قنادی | سفارش سفارشی تا تولید و تحویل |
| گل‌فروشی | سفارش مناسبتی تا ارسال و تحویل |
| خشکشویی | پذیرش تا مراحل پردازش و تحویل |
| خدمات نظافت | درخواست، زمان‌بندی، تخصیص و تکمیل |
| آتلیه | پروژه از درخواست تا عکاسی، ویرایش و تحویل |
| تالار | درخواست رزرو تا پیشنهاد، رزرو و اجرای رویداد |
| شرکت خدماتی | دستورکار میدانی، تخصیص، SLA و تکمیل |

برای کلینیک و دامپزشکی، جدول‌ها عمداً فقط داده زمان‌بندی غیرپزشکی را نگه می‌دارند؛ نام بیمار/حیوان، شرح مراجعه، تشخیص، نسخه و پرونده درمانی در این برش ذخیره نمی‌شوند. پیاده‌سازی پرونده پزشکی یا دامپزشکی منوط به تصویب سیاست داده حساس، دسترسی، نگهداری و حذف است.

تست IndustryVerticalsIntegrationTest.php برای هر ۱۷ صنف ایجاد رکورد، فهرست‌خوانی و انتقال وضعیت را بررسی می‌کند؛ همچنین ظرفیت رزرو سفر، اعتبار تاریخ اقامت و جداسازی Tenant/Branch را پوشش می‌دهد. کد و تست‌های فاز چهار روی commit `689eb9b3a3d85c840006c65951199938a2bc8b1d` با موفقیت کامل اعتبارسنجی شدند: Phase 4 workflow run #16 در MySQL 8 و MariaDB 10.11، شامل Migration 004، تست هر ۱۷ صنف، تست Permission/Entitlement، اجرای مجدد Migration و نصب canonical دوباره؛ PHP syntax workflow run #199 نیز موفق است. commitهای بعدی صرفاً مستندات را به‌روزرسانی کرده‌اند.

**محدوده پذیرش:** این‌ها جریان‌های اولیه API-first هستند، نه ادعای تکمیل همه جزئیات تجاری هر صنف یا آمادگی انتشار عمومی. تداخل رزرو منابع، پرداخت/تسویه، فایل‌های امن، برنامه شیفت، گزارش‌گیری تخصصی، و UX نهایی در صورت نیاز هر صنف باید در برش‌های بعدی تکمیل و پذیرش شوند.
