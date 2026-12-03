# ماتریس قابلیت‌های اجرایی ۲۱ محصول — فاز چهار

> نسخه 1.0 — 2026-12-02  
> شاخه: `phase-4/industry-products`  
> وضعیت: Baseline فنی؛ نیازمند بازبینی محصولی  
> مبنا: Registry فاز سه، سرویس‌های موجود فاز چهار، Migrationهای 003/004 و ممیزی Shared Engine

## هدف و روش خواندن

این ماتریس تعیین می‌کند هر محصول به کدام قابلیت مشترک نیاز دارد. «مشترک» به معنی یکسان‌بودن قواعد دامنه نیست؛ هر محصول می‌تواند Policy تخصصی خود را روی Engine مشترک اعمال کند.

علائم:

- **R — Required:** برای عملیات اصلی محصول ضروری است.
- **O — Optional/Conditional:** فقط در صورت ارائه آن جریان یا مدل کسب‌وکار لازم می‌شود.
- **— — Not core:** جزو هسته عملیاتی این محصول نیست.
- **D — Decision required:** قبل از ذخیره یا پردازش داده/اجرای سیاست، تصمیم مالک محصول لازم است.

## ماتریس Product × Shared Capability

| محصول | Inventory | Resource / Booking | Customer | Staff | Financial | Notification | Document | Workflow | Reporting |
|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| رستوران | R | O | R | R | R | R | O | R | R |
| کافه | R | O | R | R | R | R | O | R | R |
| سالن زیبایی | O | R | R | R | R | R | O | R | R |
| آموزشگاه | O | R | R | R | R | R | O | R | R |
| باشگاه ورزشی | O | R | R | R | R | R | O | R | R |
| کلینیک | O | R | D | R | R | R | D | R | R |
| فروشگاه پوشاک | R | — | R | O | R | O | O | R | R |
| املاک | — | O | R | R | O | R | R | R | R |
| آژانس مسافرتی | O | R | R | O | R | R | D | R | R |
| هتل و اقامتگاه | O | R | R | R | R | R | O | R | R |
| تعمیرگاه خودرو | R | R | R | R | R | R | O | R | R |
| کارواش | O | R | O | R | R | O | — | R | R |
| پت‌شاپ | R | — | R | O | R | O | O | R | R |
| دامپزشکی | O | R | D | R | R | R | D | R | R |
| قنادی | R | O | R | R | R | R | O | R | R |
| گل‌فروشی | R | O | R | R | R | R | O | R | R |
| خشکشویی | O | O | R | R | R | R | O | R | R |
| خدمات نظافت | O | R | R | R | R | R | O | R | R |
| عکاسی و آتلیه | O | R | R | R | R | R | R | R | R |
| تالار و تشریفات | O | R | R | R | R | R | R | R | R |
| شرکت خدماتی | O | R | R | R | R | R | O | R | R |

**هشدار درباره D:** در کلینیک و دامپزشکی، Customer به معنی پرونده بیمار/حیوان یا داده درمانی نیست. تا تصویب سیاست داده حساس، فقط زمان‌بندی اداری و داده حداقلی غیرحساس مجاز است. در آژانس، Document برای مدارک هویتی/سفر تا تعیین مبنای قانونی، رضایت و retention مسدود است.

## تعریف مرز هر قابلیت

### Inventory
کاتالوگ کالا/مواد، SKU و variant، واحد اندازه‌گیری، موجودی قابل حسابرسی، ledger حرکت، رزرو/آزادسازی، انتقال، خرید/برگشت و مصرف در تولید. فیلد `stock_qty` در جدول vertical به‌تنهایی موجودی معتبر محسوب نمی‌شود.

### Resource / Booking
Resource هویت مستقل و قابل تخصیص دارد؛ نمونه‌ها: اتاق، میز/فضا، نیروی ارائه‌دهنده، جایگاه تعمیر، تجهیزات، کلاس یا ظرفیت سفر. Availability، ساعات کاری، استثنا، مدت، buffer، ظرفیت، conflict و concurrency در این مرز قرار می‌گیرند. همه محصولات R لزوماً «نوبت مشتری» ندارند؛ صف، رزرو فضا و تخصیص ظرفیت نیز مصرف‌کننده همین primitives هستند.

### Customer
پروفایل و شناسه مشتری با سیاست deduplication، رضایت ارتباطی، ارتباط با سفارش/رزرو/فاکتور و scope روشن. Customer باید از رکورد خام نام/تلفن روی هر workflow متمایز باشد. داده‌های متفاوت حساس نباید صرفاً برای اشتراک‌سازی در یک پروفایل ادغام شوند.

### Staff
نیروی انسانی/عضو، نقش شغلی، مهارت، وضعیت همکاری، شعبه، availability، شیفت و assignment. مجوز کاربری از تخصص شغلی جداست؛ داشتن پروفایل Staff به معنی داشتن Permission نیست.

### Financial
قیمت‌گذاری و snapshot قیمت، تخفیف، مالیات، فاکتور، دریافت، پرداخت، refund، commission، settlement و reconciliation. وضعیت «paid» در یک workflow به‌تنهایی مدرک پرداخت نیست.

### Notification
قالب و کانال، گیرنده، رضایت و ترجیحات، صف، deduplication، retry و وضعیت تحویل. شکست provider نباید transaction دامنه را rollback یا عملیات را تکراری کند.

### Document
فایل/سند خصوصی با مالکیت دامنه، scope، authorization هنگام دانلود، نسخه، retention و audit. URL یا شناسه فایل مجوز دسترسی نیست.

### Workflow
چرخه عمر دامنه، transitionهای مجاز، actor، علت، تاریخچه، رویدادهای دامنه و SLA. Workflow مشترک فقط زیرساخت اجرای transition را مشترک می‌کند؛ State Machine هر صنف مستقل و صریح می‌ماند.

### Reporting
Read modelهای Tenant/Product/Branch-aware با grain، timezone، فرمول، فیلتر و بازه زمانی مشخص. گزارش منبع حقیقت مالی/عملیاتی نیست.

## شواهد وضع موجود و شکاف‌ها

| قابلیت | شواهد موجود | شکاف ثبت‌شده |
|---|---|---|
| Inventory | `InventoryService`، `inventory_items`، `inventory_movements` | رزرو، انتقال، خرید/تأمین‌کننده، اتصال سفارش/Recipe/BOM، برگشت و valuation کامل نیست |
| Resource/Booking | رزرو Salon و guardهای پراکنده در `IndustryVerticalService` | Resource entity و Availability Engine عمومی وجود ندارد؛ قفل Tenant موقت و coarse است |
| Customer | مدل legacy `customers` | Product/Branch lifecycle مشترک برای SaaS و deduplication تعیین نشده |
| Staff | `salon_staff` و Membership checks | Staff/Shift/Assignment عمومی وجود ندارد؛ بعضی assignmentها text هستند |
| Financial | price fields و salon commissions | Payment/refund/ledger/tax/settlement/reconciliation مشترک وجود ندارد |
| Notification | موتور عمومی شناسایی نشده | queue/template/channel/retry/delivery وجود ندارد |
| Document | مدیریت فایل legacy | authorization خصوصی، retention، versioning و download token دامنه‌ای تثبیت نشده |
| Workflow | state machineهای ثابت vertical و audit event | transition history استاندارد، action hook و SLA وجود ندارد |
| Reporting | گزارش‌های legacy | read model استاندارد Product/Branch و metric catalog وجود ندارد |

## قواعد طبقه‌بندی و تغییر ماتریس

1. هر خانه R/O/D باید به حداقل یک سناریوی پذیرش در `phase-4-acceptance-scenarios-fa.md` ارجاع داده شود.
2. O به معنی «در این محصول هرگز لازم نیست» نیست؛ فقط خارج از مسیر اصلی تعریف‌شده در این baseline است.
3. تغییر R به O یا — باید دلیل دامنه‌ای و تأیید محصولی داشته باشد.
4. هر capability جدید ابتدا در Registry و سپس در این ماتریس ثبت شود؛ از ساخت entitlement مبهم یا تکراری جلوگیری شود.
5. این ماتریس اولویت تجاری، قیمت پلن یا تقاضای بازار را تعیین نمی‌کند.
6. تا زمان انتخاب محصولات پایلوت و بازبینی مالک محصول، وضعیت سند Baseline/In Review است، نه Accepted.

## تصمیم‌های باز

- انتخاب محصولات پایلوت برای پذیرش عمیق و اعتبارسنجی جریان‌های واقعی.
- سیاست Customer identity و deduplication در محصولاتی که داده حساس دارند.
- دامنه اسناد مسافرتی، درمانی و قراردادها و دوره retention.
- قواعد Financial، ارز/واحد پول، مالیات، refund و commission.
- تعیین اینکه میز رستوران/کافه و صف کارواش از Resource Engine کامل استفاده کنند یا از ظرفیت/queue primitives محدود.
