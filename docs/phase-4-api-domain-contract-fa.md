# قرارداد مشترک API و دامنه — فاز چهار

> نسخه 1.0 — 2026-12-02  
> وضعیت: قرارداد هدف / In Review  
> این سند توصیف وضع موجود و قرارداد پیشنهادی را از هم جدا می‌کند؛ درج یک قرارداد در این سند به معنی پیاده‌سازی آن نیست.

## 1. وضع موجود قابل اتکا

### ۱۷ vertical اولیه

قرارداد فعلی در `docs/phase-4-vertical-api-contract-fa.md` سه عملیات را تعریف می‌کند:

- `GET /tenant/products/{productId}/industry-workflow`
- `POST /tenant/products/{productId}/industry-workflow`
- `POST /tenant/products/{productId}/industry-workflow/{recordId}/transition`

Scope فعلی: Tenant + Product + Branch. در GET، limit حداکثر ۱۰۰ و status اختیاری است. در POST، جدول و ستون از ورودی انتخاب نمی‌شوند و فیلدها از allow-list ثابت می‌آیند. Update/Delete عمومی وجود ندارد.

### چهار محصول اولیه

سرویس‌های اختصاصی برای Inventory، Hospitality/Kitchen، Salon و Education وجود دارند؛ قراردادهای endpoint آن‌ها باید با route/controllerهای واقعی در هر توسعه همگام شوند. این سند برای آن‌ها route جدیدی را به‌عنوان مسیر موجود ادعا نمی‌کند.

## 2. زنجیره اجباری Authorization

هر درخواست عملیاتی باید به ترتیب مفهومی موارد زیر را بررسی کند:

1. Authentication و اعتبار نشست/توکن.
2. Tenant membership فعال و Tenant context معتبر.
3. Product متعلق به Tenant/Industry context درخواست.
4. Subscription فعال برای همان Product، در مسیرهایی که اشتراک شرط دسترسی است.
5. Entitlement قابلیت/سقف مربوط.
6. ModuleAccess و وابستگی‌های required.
7. Permission عملیاتی برای action مشخص.
8. Branch scope و دسترسی actor به آن شعبه.
9. CSRF برای درخواست‌های state-changing مبتنی بر cookie/session.
10. اعتبارسنجی ورودی و invariant دامنه.

ترتیب داخلی implementation می‌تواند با طراحی SaaS Core سازگار باشد، اما نتیجه امنیتی نباید با مخفی‌کردن UI یا اعتماد به شناسه ارسالی حاصل شود.

## 3. قرارداد هویت و Scope

- `tenant_id`, `product_id`, `branch_id` از context معتبر سمت سرور به دست می‌آیند؛ client نمی‌تواند با payload آن‌ها را override کند.
- `record_id` فقط در scope جاری resolve می‌شود. Query بدون تمام scopeهای لازم ممنوع است.
- Branch صفر فقط به معنای scope سراسری/legacy طبق semantics تعریف‌شده است؛ مجوز مشاهده همه شعب را خودکار ایجاد نمی‌کند.
- هر FK بین جداول دامنه‌ای باید تعلق موجودیت فرزند و والد به Tenant/Product/Branch سازگار را در service layer enforce کند؛ FK ساده به id به تنهایی کافی نیست.
- تغییر Branch نیازمند command مدیریتی و بررسی هر دو scope مبدأ/مقصد است.

## 4. قرارداد پیشنهادی خواندن مجموعه

نمونه مفهومی، نه route فعلی:

`GET {collection}?limit=50&cursor=...&status=...&from=...&to=...&sort=created_at:desc`

قواعد:
- limit پیش‌فرض محدود و سقف سخت (پیشنهاد: 100).
- pagination پایدار با cursor بر اساس کلید مرتب‌سازی + id؛ offset عمیق برای داده‌های بزرگ ترجیح داده نشود.
- sort field فقط allow-list؛ جهت فقط asc/desc.
- فیلترهای هر دامنه typed و allow-listed باشند؛ query string هرگز به SQL identifier تبدیل نشود.
- همه نتایج scope شده و ترتیب deterministic داشته باشند.
- response شامل items و page metadata باشد؛ فیلدهای داخلی حساس حذف شوند.

## 5. قرارداد پیشنهادی Detail و Mutation

هر منبع عملیاتی باید متناسب با دامنه، این رفتارها را داشته باشد:

- Detail با scope کامل.
- Create با server-owned scope و actor.
- Update با allow-list فیلدهای قابل ویرایش؛ فیلدهای immutable مانند tenant/product/creator/status کنترل‌نشده قابل mass assignment نباشند.
- Domain commands برای transitionهای حساس به جای PATCH عمومی.
- Cancel/Archive به‌صورت command صریح با reason در موارد لازم.
- Delete فیزیکی فقط برای داده موقت/غیرمالی و طبق retention policy؛ عملیات مالی و audit نباید حذف فیزیکی شوند.
- هر mutation خروجی قابل ردیابی و status جدید را برگرداند.

## 6. قرارداد Command، Idempotency و Concurrency

- Commandهای دارای side effect باید `Idempotency-Key` پایدار بپذیرند؛ کلید در scope Tenant + Product + actor/operation نگهداری شود.
- تکرار همان کلید و payload باید همان نتیجه قبلی را برگرداند؛ همان کلید با payload متفاوت باید conflict شود.
- کلید idempotency باید با نتیجه command در یک transaction ثبت شود؛ ذخیره جداگانه بدون تضمین اتمیک کافی نیست.
- commandهای رقابتی باید row lock روی resource/aggregate مناسب یا constraint اتمیک داشته باشند؛ قفل Tenant فقط راهکار موقت است.
- برای updateهای قابل ویرایش، optimistic concurrency با version/ETag پیشنهاد می‌شود؛ نسخه قدیمی باید conflict برگرداند.
- زمان‌ها در ذخیره‌سازی با قرارداد timezone واحد و در API با offset یا timezone شناسه‌دار تفسیر شوند؛ استفاده از DATETIME بدون timezone باید به‌عنوان محدودیت شناخته شود تا policy نهایی تصویب شود.

## 7. قرارداد خطا

نگاشت پیشنهادی:

| HTTP | معنی |
|---|---|
| 400 | ساختار درخواست/پارامتر کلی نامعتبر |
| 401 | احراز هویت نامعتبر یا منقضی |
| 403 | actor احراز شده اما مجوز/entitlement/module access ندارد |
| 404 | منبع در scope جاری وجود ندارد؛ برای جلوگیری از افشای وجود منبع خارج از scope |
| 409 | تعارض وضعیت، uniqueness، ظرفیت، concurrency یا idempotency |
| 422 | ورودی از نظر نوع/قواعد دامنه معتبر نیست |
| 429 | محدودیت نرخ درخواست |
| 500 | خطای غیرمنتظره با شناسه correlation، بدون افشای SQL/stack |

**شکاف موجود:** قرارداد عمودی فعلی گزارش می‌کند Domain error مربوط به رکورد خارج از scope/transition نامعتبر در لایه API به 403 نگاشت می‌شود. این رفتار باید در بازبینی API اصلاح یا مستند شود تا 403 فقط برای authorization و 404/409/422 برای خطاهای دامنه‌ای استفاده شوند. از افشای وجود شناسه در scope دیگر جلوگیری شود.

ساختار پیشنهادی خطا:

```json
{
  "error": {
    "code": "resource_conflict",
    "message": "The requested resource is not available.",
    "fields": {},
    "correlation_id": "opaque-id"
  }
}
```

متن خطا نباید SQL، stack trace، شناسه داخلی حساس یا اطلاعات Tenant دیگر را افشا کند.

## 8. Audit و Domain Events

برای commandهای مهم ثبت شود:
- actor و زمان؛
- Tenant/Product/Branch scope؛
- aggregate type/id؛
- action/event key؛
- before/after یا payload حداقلی و امن؛
- correlation/idempotency reference.

داده حساس، رمز، token، اطلاعات درمانی و محتوای کامل فایل در audit payload/log ثبت نشود. Eventهای بیرونی پس از commit و از طریق outbox/queue قابل اتکا منتشر شوند؛ ارسال مستقیم provider در transaction دامنه ممنوع است.

## 9. قراردادهای مشترک دامنه

### Inventory
هر حرکت دارای item، scope، مقدار علامت‌دار، واحد، نوع، reference منبع، actor و زمان است. مانده از ledger/تراکنش معتبر محاسبه یا materialize می‌شود؛ هرگز با تغییر آزاد `stock_qty` مستقل از ledger تغییر نمی‌کند.

### Resource / Booking
رزرو به Resource ID واقعی و بازه زمانی نیمه‌باز `[start, end)` متصل است. Conflict باید overlap واقعی را تشخیص دهد؛ exact timestamp کافی نیست. ظرفیت تجمیعی روی aggregate/departure مشخص enforce می‌شود.

### Customer
Customer ID در scope مشخص resolve می‌شود؛ اطلاعات تماس و رضایت از workflow snapshot جداست. Deduplication خودکار بدون policy و شواهد کافی ممنوع.

### Staff
Staff assignment به شناسه معتبر Staff/Membership و Branch scope متصل می‌شود؛ نام آزاد به‌تنهایی assignment معتبر نیست. Permission کاربر از qualification شغلی جداست.

### Financial
سفارش/رزرو، invoice، payment و settlement وضعیت‌های مستقل دارند. هر حرکت مالی immutable، قابل ارجاع و idempotent است. مبلغ ثبت‌شده روی workflow اثبات پرداخت نیست.

### Notification
Notification از event دامنه تولید می‌شود؛ consent و channel preference قبل از ارسال بررسی؛ retry و deduplication مستقل از command اصلی.

### Document
فایل private با domain owner و scope ذخیره می‌شود؛ authorization هنگام هر read/download بررسی می‌شود؛ لینک موقت قابلیت لغو/انقضا دارد.

### Workflow / Reporting
transition history از وضعیت فعلی جدا و append-only است؛ reporting read model با grain و فرمول مستند از داده scope‌شده ساخته می‌شود.

## 10. APIهای اتصال Shared Engine به محصولات

### Inventory Recipe / Kitchen Consumption

- `GET /tenant/products/{productId}/inventory/recipes`
- `POST /tenant/products/{productId}/inventory/recipes/{catalogProductId}`

نمونه body برای ثبت Recipe:

```json
{
  "code": "ESPRESSO",
  "name": "Espresso",
  "lines": [
    { "inventory_item_id": 42, "quantity_per_unit": "18.000" }
  ]
}
```

مقدار `quantity_per_unit` همیشه در واحد پایه Inventory Item ثبت می‌شود. هنگام transition اولین Kitchen Ticket از `queued` به `preparing`، مواد Recipe در همان transaction مصرف می‌شوند. نبود موجودی آزاد کافی باید کل transition را rollback کند. تکرار transition یا retry نباید movement جدید ایجاد کند.

### CRM / Workforce link برای vertical record

- `GET /tenant/products/{productId}/industry-workflow/{recordId}/links`
- `POST /tenant/products/{productId}/industry-workflow/{recordId}/links`

نمونه body:

```json
{
  "customer_id": 81,
  "staff_id": 27,
  "starts_at": "2027-01-15 12:00:00",
  "ends_at": "2027-01-15 13:00:00"
}
```

Customer ID باید از CRM همان Tenant/Product/Branch باشد. Staff ID باید Staff Profile فعال و مجاز باشد. در صورت ارسال `staff_id`، زمان شروع و پایان صریح لازم است؛ API زمان را از متن آزاد یا SLA حدس نمی‌زند. تخصیص به Resource و Booking مشترک متصل و audit می‌شود.

### Booking link برای vertical reservation

- `POST /tenant/products/{productId}/industry-workflow/{recordId}/links/booking`

نمونه body:

```json
{
  "code": "HOTEL-RES-001",
  "title": "Hotel room 101",
  "starts_at": "2027-01-15 14:00:00",
  "ends_at": "2027-01-17 12:00:00",
  "idempotency_key": "hotel-booking-0001",
  "customer_id": 81,
  "resources": [
    { "resource_id": 55, "capacity_units": 1 }
  ]
}
```

Resourceها باید قبلاً در همان scope ساخته شده باشند. ظرفیت، overlap، branch scope و idempotency توسط ResourceBookingService enforce می‌شوند. هر رکورد vertical حداکثر یک Booking link مستقل دارد؛ رکوردی که از قبل Booking ناشی از Staff Assignment دارد، نمی‌تواند بدون جریان reassignment یک Booking دوم بگیرد.

### Salon Appointment

مسیر قبلی Salon حفظ شده است؛ `customer_id` و `idempotency_key` اختیاری به body افزوده شده‌اند. Staff به Resource و Appointment به Booking مشترک وصل می‌شود. وضعیت Booking و Appointment در یک transaction تغییر می‌کند.

## 11. موارد نیازمند تصمیم مالک محصول

- استاندارد timezone کسب‌وکار و نمایش/ذخیره زمان.
- واحد پول و precision/rounding، مالیات و سیاست‌های refund/commission.
- سیاست deduplication و مرز هویت مشتری در بین Productها.
- دوره retention و حذف اسناد و داده‌های حساس.
- سیاست داده درمانی و اسناد هویتی سفر.
- سقف pagination/rate limit و نیاز به API versioning بر اساس deployment.

تا زمان تصمیم، کد نباید policy مالی/حقوقی یا پردازش داده حساس را حدس بزند.
