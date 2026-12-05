# ماتریس تکمیل Dashboard Engine برای ۲۱ محصول

نسخه: 1.0  
تاریخ ممیزی: 2026-12-05  
شاخه پیاده‌سازی: `feat/dashboard-industry-workflows-phase-4`  
PR: #21  
وضعیت: ممیزی کد و تست‌های خودکار؛ پذیرش مرورگر محلی هنوز انجام نشده است.

## روش طبقه‌بندی

- **Generic workflow**: از قرارداد مشترک Dashboard Engine و سرویس دامنه همان Vertical استفاده می‌کند.
- **Specialist workflow**: به‌دلیل مدل دامنه متفاوت، adapter و API اختصاصی دارد.
- وجود یک manifest یا بازشدن Preview به‌تنهایی به معنی آماده‌بودن جریان عملیاتی نیست.
- Travel در `IndustryVerticalService` یک تعریف legacy دارد، اما Dashboard Engine برای رزرو/حرکت مسافر از lifecycle اختصاصی Travel استفاده می‌کند و transition عمومی آن را فعال نمی‌کند.

## ماتریس محصول‌ها

| محصول | نوع اتصال | فهرست و جزئیات | ایجاد | تغییر وضعیت | ویرایش | جریان تخصصی |
|---|---|---|---|---|---|---|
| رستوران | Specialist | سفارش و تاریخچه | سفارش/تیکت آشپزخانه | سفارش و تیکت | از مسیر سرویس دامنه | Kitchen ticket و رویدادها |
| کافه | Specialist | سفارش و تاریخچه | سفارش/تیکت آشپزخانه | سفارش و تیکت | از مسیر سرویس دامنه | Kitchen ticket و رویدادها |
| سالن زیبایی | Specialist | نوبت و تاریخچه | رزرو با کاتالوگ شعبه | State Machine نوبت | از مسیر سرویس دامنه | سرویس، کارکنان و Booking |
| آموزشگاه | Specialist | هنرجو، دوره، کلاس، ثبت‌نام، حضور و غیاب | Forms Engine | Actions/Forms و سرویس آموزش | هنرجو از Actions Engine | CRM، Resource، کلاس، ثبت‌نام، انتقال و حضور و غیاب |
| باشگاه ورزشی | Generic | رکورد و تاریخچه | Forms Engine | Actions Engine | — | سرویس دامنه باشگاه |
| کلینیک | Generic | رکورد و تاریخچه | Forms Engine | Actions Engine | — | سرویس Vertical و محدودیت‌های داده حساس |
| فروشگاه پوشاک | Generic | رکورد و تاریخچه | Forms Engine | Actions Engine | Forms Engine | Inventory-backed fields |
| املاک | Generic | رکورد و تاریخچه | Forms Engine | Actions Engine | — | State Machine فایل ملک |
| آژانس مسافرتی | Specialist | Trip، Departure، مسافران و تاریخچه | فرم‌های اختصاصی سفر و رزرو | lifecycle اختصاصی Departure/Booking | تغییر زمان حرکت از سرویس دامنه | ظرفیت Resource، CRM، رزرو و لغو مسافر |
| هتل | Generic | رکورد و تاریخچه | Forms Engine | Actions Engine | — | سرویس Vertical و قواعد رزرو |
| تعمیرگاه خودرو | Generic | رکورد و تاریخچه | Forms Engine | Actions Engine | — | State Machine دستورکار |
| کارواش | Generic | رکورد و تاریخچه | Forms Engine | Actions Engine | — | State Machine صف و شست‌وشو |
| پت‌شاپ | Generic | رکورد و تاریخچه | Forms Engine | Actions Engine | Forms Engine | Inventory-backed fields |
| دامپزشکی | Generic | رکورد و تاریخچه | Forms Engine | Actions Engine | — | سرویس Vertical و محدودیت‌های داده حساس |
| قنادی | Generic | رکورد و تاریخچه | Forms Engine | Actions Engine | Forms Engine | جریان سفارش و تولید دامنه |
| گل‌فروشی | Generic | رکورد و تاریخچه | Forms Engine | Actions Engine | Forms Engine | جریان سفارش و تحویل دامنه |
| خشکشویی | Generic | رکورد و تاریخچه | Forms Engine | Actions Engine | Forms Engine | جریان سفارش و تحویل دامنه |
| خدمات نظافت | Generic | رکورد و تاریخچه | Forms Engine | Actions Engine | — | State Machine درخواست خدمات |
| عکاسی و آتلیه | Generic | رکورد و تاریخچه | Forms Engine | Actions Engine | — | پکیج و رزرو تخصصی دامنه |
| تالار و تشریفات | Generic | رکورد و تاریخچه | Forms Engine | Actions Engine | — | پکیج، فضا و رزرو تخصصی دامنه |
| شرکت خدماتی | Generic | رکورد و تاریخچه | Forms Engine | Actions Engine | — | دستورکار و تخصیص خدمات |

## پوشش Generic Workflow

برای ۱۶ محصول Generic، قرارداد مشترک موارد زیر را فراهم می‌کند:

1. دریافت تعریف و فیلدهای فرم از سرویس دامنه؛ Manifest سمت کلاینت handler یا SQL تعیین نمی‌کند.
2. ایجاد رکورد از طریق Forms Engine.
3. جزئیات و تاریخچه محدود به Tenant/Product/Branch.
4. دریافت transitionهای مجاز از تعریف server-owned و اجرای آن‌ها از Actions Engine.
5. بررسی مجدد Permission، محدوده و invariant در سرویس دامنه.
6. ویرایش جزئی فقط برای محصولاتی که سرویس دامنه آن را صریحاً پشتیبانی می‌کند: پوشاک، پت‌شاپ، قنادی، گل‌فروشی و خشکشویی. برای سایر Verticalها دکمه ویرایش ساختگی اضافه نشده است.

## پوشش Specialist Workflow

### رستوران و کافه
- سفارش و تاریخچه وضعیت.
- ساخت و مدیریت تیکت آشپزخانه.
- جلوگیری از تغییر عمومی سفارشی که مالکیت آن به تیکت آشپزخانه منتقل شده است.
- تاریخچه رویدادهای تیکت.

### سالن زیبایی
- جزئیات و تاریخچه نوبت.
- ایجاد رزرو با Service و Staff واقعی و محدود به شعبه.
- اجرای transitionهای تعریف‌شده توسط SalonService.

### آژانس مسافرتی
- فهرست Trip و Departure و منابع ظرفیت.
- ایجاد Trip/Departure.
- رزرو مسافر با مشتری CRM.
- نمایش ظرفیت تخصیص‌یافته و فهرست مسافران.
- لغو رزرو مسافر و تغییر زمان حرکت از Booking/Departure domain service.

### آموزشگاه
- ایجاد هنرجو با Forms Engine؛ ویرایش و بایگانی با Actions Engine.
- اتصال هنرجو به پرونده CRM.
- ایجاد و انتشار/بایگانی دوره.
- ایجاد کلاس و تغییر چرخه عمر آن.
- اتصال کلاس به Resource کلاس‌درس و Staff دارای پروفایل فعال و availability زمان‌بندی‌شده.
- ثبت‌نام، انتقال ثبت‌نام و کنترل ظرفیت.
- ثبت و مشاهده حضور و غیاب.
- فهرست دوره‌ها، کلاس‌ها، ثبت‌نام‌ها و تاریخچه حضور و غیاب.

## شواهد تست خودکار

- `tests/Integration/IndustryVerticalsIntegrationTest.php`: پوشش جریان‌های عمومی Vertical، transitionها، محدوده‌ها و تست‌های منفی دامنه.
- `tests/Integration/IndustryProductsIntegrationTest.php`: پوشش محصول‌های تخصصی، Education، CRM، Resource/Booking، کلاس، ثبت‌نام، حضور و غیاب و جریان‌های وابسته.
- `tests/Unit/DashboardFormEngineTest.php` و `tests/Unit/DashboardActionEngineTest.php`: قرارداد، validation، registry، authorization و idempotency.
- GitHub Actions برای PHP 8.1، MySQL 8.0 و MariaDB 10.11 اجرا می‌شود.
- `tests/Browser/dashboard-engine-ui.test.js` با Playwright یک smoke test واقعی Chromium برای فرم کلاس اجرا می‌کند: placeholder اجباری، جلوگیری از submit ناقص، ارسال branch_id در query/body و نمایش خطای API.
- این browser smoke از API fixture کنترل‌شده استفاده می‌کند؛ آن را با live end-to-end یا پذیرش XAMPP اشتباه نگیرید.

## محدودیت‌های پذیرش باقی‌مانده

این موارد کدنویسی بک‌اندِ مسدودشده نیستند؛ به اجرای واقعی رابط کاربری و شواهد محیطی نیاز دارند:

1. مرورگر/XAMPP: بازکردن و کار با Preview هر ۲۱ محصول در محیط محلی.
2. مرور UX در اندازه‌های دسکتاپ، تبلت و موبایل؛ RTL و حالت‌های empty/loading/forbidden/error.
3. ثبت شواهد تصویری یا گزارش اجرای مرورگر برای مسیرهای نماینده.
4. گسترش browser E2E از smoke test فعلی به جریان‌های واقعی نماینده هر پنج adapter تخصصی و چند Vertical عمومی؛ سپس اتصال به backend تستی به‌جای fixture برای اثبات ارتباط کامل UI/API.

**قانون صداقت وضعیت:** تست PHP و CI جایگزین پذیرش مرورگر نیستند. تا زمان ثبت شواهد بالا، مرحله ۴ از نظر پیاده‌سازی سرویس و integration می‌تواند سبز باشد، اما از نظر پذیرش نهایی Complete اعلام نمی‌شود.
