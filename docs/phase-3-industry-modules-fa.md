# فاز سه — Industry Registry و معماری ماژول‌ها

> وضعیت: پیاده‌سازی اولیه روی شاخه `phase-3/industry-modules`؛ در انتظار CI، بازبینی و تأیید محصولی  
> تاریخ: ۱۴۰۵/۰۹/۱۱  
> دامنه: توسعه SaaS Core فاز یک؛ بدون شروع فاز دو و بدون ساخت کامل محصولات فاز چهار

## ۱. هدف و مرز فاز

این فاز رجیستری پایه Industry/Product/Module فاز یک را به یک سازوکار قابل اعتبارسنجی برای تعریف قابلیت‌های صنفی، ثبت نسخه‌های ماژول، وابستگی‌ها و ترکیب محصول تبدیل می‌کند.

خروجی این فاز «موتور ماژولار و قرارداد اجرایی» است؛ نه ۲۱ محصول آماده فروش. هر محصول صنفی همچنان در فاز چهار باید مدل داده، گردش‌کار، API، رابط، تست پذیرش و سیاست عملیاتی واقعی خودش را دریافت کند.

### تصمیم درباره فاز دو

فاز دو بنا به درخواست مالک محصول فعلاً Skip است. فاز سه به Dashboard Engine پیاده‌سازی‌شده وابسته نشده است؛ Manifest فقط شناسه‌های مجاز `pages`، `widgets`، `routes` و `events` را ثبت می‌کند. اتصال اجرایی آن‌ها به Navigation/Page/Widget Engine پس از اجرای فاز دو انجام می‌شود. در این فاز هیچ route یا component به‌صورت خودکار از JSON اجرا یا include نمی‌شود.

## ۲. معماری و اصول

- الگوی استقرار: Modular Monolith؛ نه Microservices و نه Plugin Runtime عمومی.
- کاتالوگ ماژول‌ها و Manifest metadata در DB نگهداری می‌شوند؛ کد اجرایی ماژول فقط از سورس کنترل‌شده و deployشده می‌آید.
- Manifest داده است، نه کد. هیچ `include`، مسیر PHP، SQL، callback یا URL اجرایی از DB/Manifest پذیرفته نمی‌شود.
- هر ماژول مالک مدل، قواعد، سرویس‌ها، API، permission، entitlement، داده و تست‌های دامنه خودش است.
- Shared Module فقط وقتی ساخته می‌شود که قواعد دامنه واقعاً مشترک باشند؛ شباهت نام/ظاهر UI کافی نیست.
- ماژول صنفی به جدول یا کلاس داخلی ماژول نامرتبط query مستقیم نمی‌زند؛ ارتباط از interface یا event versioned انجام می‌شود.
- وابستگی چرخه‌ای ممنوع است. وابستگی‌های لازم در زمان اعتبارسنجی ترکیب محصول resolve می‌شوند.
- خاموش‌کردن ماژول، داده‌های Tenant را حذف نمی‌کند.
- تا وقتی یک Product منتشرشده از ماژول استفاده می‌کند (مستقیم یا از طریق dependency)، تغییر نسخه جاری یا پایین آوردن وضعیت آن ماژول مسدود است؛ ابتدا Product باید به وضعیت maintenance/testing منتقل شود. این نسخه runtime چند نسخه هم‌زمان را اجرا نمی‌کند.
- Permission، Entitlement، وضعیت انتشار و Tenant/Branch scope چهار کنترل جدا هستند و در Backend ارزیابی می‌شوند.

## ۳. کاتالوگ ۲۱ محصول صنفی

Migration فاز سه برای هر Industry شناخته‌شده یک Product با وضعیت `development` ثبت می‌کند. محصول عمومی قدیمی `menuchi-core` حفظ می‌شود؛ در نتیجه تعداد محصولات در نصب canonical برابر ۲۲ است (۲۱ محصول صنفی + محصول عمومی سازگاری).

| صنف | Product slug | قابلیت‌های دامنه‌ای ثبت‌شده |
|---|---|---|
| رستوران و فست‌فود | `restaurant-management` | سفارش، میز، گردش آشپزخانه |
| کافه | `cafe-management` | سفارش، منو، مواد اولیه |
| آموزشگاه و مدرسه | `education-management` | هنرجو، دوره و کلاس، حضور و غیاب |
| سالن زیبایی | `salon-management` | نوبت‌دهی، متخصصان، کمیسیون |
| باشگاه ورزشی | `gym-management` | عضویت، کلاس و سانس، ورود اعضا |
| کلینیک | `clinic-management` | نوبت و پذیرش، پزشک و شیفت، کنترل داده حساس |
| پوشاک | `apparel-management` | کالا و تنوع، موجودی، مرجوعی |
| املاک | `real-estate-management` | فایل ملک، سرنخ، بازدید |
| آژانس مسافرتی | `travel-agency-management` | رزرو سفر، مسافران، مدارک سفر |
| هتل و اقامتگاه | `hotel-management` | اتاق و ظرفیت، رزرو اقامت، خدمات مهمان |
| تعمیرگاه خودرو | `auto-repair-management` | خودرو و پذیرش، دستورکار، قطعات |
| کارواش | `car-wash-management` | صف خدمات، خدمات و بسته‌ها، اعتبار مشتری |
| پت‌شاپ | `pet-shop-management` | کاتالوگ، موجودی، سفارش فروشگاه |
| دامپزشکی | `veterinary-management` | حیوان و سرپرست، مراجعه، پرونده درمانی حساس |
| قنادی | `bakery-management` | سفارش سفارشی، برنامه تولید، مواد اولیه |
| گل‌فروشی | `florist-management` | سفارش گل، مناسبت‌ها، تحویل |
| خشکشویی | `laundry-management` | پذیرش اقلام، مراحل پردازش، تحویل |
| خدمات نظافت | `cleaning-management` | درخواست خدمت، زمان‌بندی نیرو، چک‌لیست |
| عکاسی و آتلیه | `photography-management` | پروژه، رزرو جلسه، فایل و خروجی |
| تالار و تشریفات | `event-venue-management` | رزرو رویداد، پکیج، قرارداد |
| شرکت خدماتی | `field-service-management` | دستورکار، اعزام نیرو، SLA و گزارش |

رجیستری اولیه ۶۳ capability را با وضعیت `planned` نگه می‌دارد. این وضعیت عمدی است: ثبت نیازمندی به معنی وجود کد، انتشار یا آمادگی فروش نیست. وضعیت فقط پس از پیاده‌سازی و تست واقعی باید به `available` تغییر کند.

### نکته‌های دامنه‌ای مهم

- Clinic و Veterinary از نظر سطح حساسیت اطلاعات، مجوز، audit و نگهداری داده نیازمند سیاست جداگانه‌اند؛ وجود قابلیت اداری نوبت‌دهی به معنی مجاز بودن ذخیره پرونده پزشکی نیست.
- Education، Salon و Gym ممکن است از ابزارهای زمان‌بندی مشترک استفاده کنند، اما ظرفیت کلاس، طول خدمت، اعتبار جلسه و recurrence قواعد یکسانی ندارند.
- Apparel، Pet Shop، Bakery و Florist می‌توانند زیرساخت Catalog/Inventory را به اشتراک بگذارند؛ variant، تولید، فسادپذیری و تحویل همچنان دامنه‌های تخصصی می‌مانند.
- Real Estate، Travel و Hotel از نظر «رزرو/مخاطب» شبیه به نظر می‌رسند، ولی چرخه عمر فایل ملک، سفر و اقامت نباید به یک مدل رزرو اجباری تقلیل یابد.
- Workshop، Laundry، Cleaning و Field Service همگی گردش کار دارند، اما دستورکار تعمیر، رهگیری اقلام، برنامه اعزام و SLA یکی نیستند.

## ۴. Shared Modules و مرز مالکیت

این‌ها کاندیدهای منطقی‌اند، نه الزام به ساخت همه در این فاز:

| Shared capability | مسئولیت مشترک | چیزی که مشترک نمی‌شود |
|---|---|---|
| Identity & Membership | هویت، عضویت و انتخاب Tenant | نقش عملیاتی صنفی |
| Authorization | Permission و policy enforcement | قوانین تخصصی عملیات |
| Branch Context | شعبه و scope دسترسی | مفهوم شعبه/منبع در هر دامنه |
| Audit | ثبت عامل، رخداد و context | معنای تجاری رخداد |
| Files & Media | ذخیره امن، مالکیت و دسترسی | ساختار پرونده پزشکی یا تحویل پروژه |
| Notifications | کانال، صف و template delivery | رویداد و محتوای دامنه |
| Reporting Infrastructure | فیلتر Tenant، export و اجرای گزارش | تعریف KPI و معنای شاخص |
| Scheduling primitives | تقویم، بازه زمانی و availability primitives | ظرفیت کلاس، نوبت خدمت، اتاق و اعزام |
| Catalog primitives | شناسه، دسته‌بندی و جست‌وجوی پایه | Variant پوشاک، رسپی، محصول گل یا قطعه خودرو |
| Inventory primitives | دفتر موجودی و انبار در صورت تطابق | تولید، سری ساخت، lot و سیاست فسادپذیری |
| Payment ledger | ثبت پرداخت/تراکنش و audit | بیعانه، اقساط، تسویه، refund و کمیسیون |

Shared module نباید با شرط‌های متعدد `if industry === ...` به محل انباشتن رفتارهای متفاوت تبدیل شود.

## ۵. قرارداد Manifest ماژول

نسخه اول Manifest با `schema_version=1` تعریف شده و کلیدهای مجاز آن محدود است:

- `schema_version`: نسخه ساختار Manifest.
- `type`: یکی از `shared` یا `industry`.
- `core_constraint`: نسخه‌های سازگار SaaS Core.
- `industries`: صنف‌های پشتیبانی‌شده؛ برای ماژول industry حداقل یک مورد الزامی است.
- `dependencies`: فهرست ماژول، constraint نسخه و نوع وابستگی.
- `permissions`: شناسه مجوزهایی که ماژول نیاز دارد.
- `entitlements`: کلیدهای boolean لازم برای فعال بودن ماژول.
- `routes`, `pages`, `widgets`, `events`: شناسه‌های metadata؛ نه کد اجرایی.
- `capabilities`: اتصال ماژول به capabilityهای صنفی با حالت provides/extends/requires.
- `data`: نام جدول‌های تحت مالکیت و اعلام Tenant/Branch/sensitive scope.
- `settings_schema`: schema تنظیمات ماژول؛ JSON metadata بدون کد اجرایی. در نسخه اول object و propertyهای تخت با type/enum/min/max/minLength/maxLength پشتیبانی می‌شوند؛ config محصول JSON object با سقف ۱۶KB است.

نمونه:

```php
return [
    'schema_version' => 1,
    'type' => 'industry',
    'core_constraint' => '^1.0.0',
    'industries' => ['salon'],
    'dependencies' => [
        ['module' => 'shared-calendar', 'constraint' => '^1.0.0', 'type' => 'required'],
    ],
    'permissions' => ['salon.appointments.view', 'salon.appointments.manage'],
    'entitlements' => ['salon.appointments.enabled'],
    'routes' => ['salon.appointments.list', 'salon.appointments.create'],
    'pages' => ['salon.appointments.index'],
    'widgets' => ['salon.appointments.today'],
    'events' => ['salon.appointment.booked.v1'],
    'capabilities' => [
        ['industry' => 'salon', 'key' => 'salon.appointments', 'mode' => 'provides'],
    ],
    'data' => [
        'tables' => ['salon_appointments'],
        'tenant_scoped' => true,
        'branch_scoped' => true,
        'sensitive' => false,
    ],
];
```

### اعتبارسنجی Manifest

- کلید ناشناخته رد می‌شود.
- شناسه‌ها، فهرست‌ها، نسخه‌ها و dependency type اعتبارسنجی می‌شوند.
- ماژول industry باید صنف‌های پشتیبانی‌شده را صریح اعلام کند.
- capability باید از قبل برای همان صنف در Registry تعریف شده باشد.
- permissionها و entitlementها در جداول مرجع ثبت و به ماژول متصل می‌شوند.
- هیچ Manifest یا JSON config اجازه include، eval، SQL دلخواه یا handler دلخواه ندارد.

## ۶. نسخه‌بندی و سازگاری

- نسخه ماژول از Semantic Versioning ساده `MAJOR.MINOR.PATCH` پیروی می‌کند؛ prerelease در نسخه اول پذیرفته نیست.
- هر نسخه در `module_versions` یک snapshot مستقل از Manifest و checksum دارد.
- تغییر Manifest با همان نسخه ممنوع است؛ برای تغییر قرارداد باید نسخه جدید ثبت شود.
- نسخه جاری ماژول نمی‌تواند به نسخه پایین‌تر برگردد.
- constraintهای پشتیبانی‌شده در نسخه اول: `*`، نسخه دقیق، `^x.y.z`، `~x.y.z` و `>=x.y.z`.
- در این نسخه فقط یک نسخه اجرایی جاری از هر ماژول در deployment فعال است؛ `version_constraint` نسخه جاری را validate می‌کند و snapshotهای قدیمی برای audit/compatibility نگهداری می‌شوند، نه اینکه runtime هم‌زمان چند نسخه از کد را اجرا کند.
- dependency solver عمومی یا rangeهای پیچیده در این مرحله ساخته نمی‌شود.
- نسخه Core فعلی برای ارزیابی constraint برابر `1.0.0` است؛ هنگام انتشار breaking change در Core باید این مقدار و قرارداد compatibility با ADR جدید به‌روزرسانی شود.
- dependencyهای required به‌صورت transitive resolve می‌شوند؛ optional خودکار فعال نمی‌شود؛ conflicts باعث invalid شدن ترکیب می‌شود.
- چرخه وابستگی، نسخه ناسازگار، ماژول disabled و ماژول صنفی ناسازگار با Product رد می‌شوند.
- انتشار یک Module فقط وقتی مجاز است که dependency graph اجباری آن بدون cycle باشد، Core constraint و version constraintها معتبر باشند و تمام dependencyهای required قبلاً published شده باشند.

## ۷. مدل داده افزوده‌شده

Migration افزایشی `002_industry_modules.sql` این بخش‌ها را اضافه می‌کند. ایجاد جدول‌ها با `IF NOT EXISTS` و افزودن ستون‌ها با بررسی `information_schema` انجام می‌شود تا در صورت توقف بین statementها، اجرای مجدد روی دیتابیس disposable یا Staging قابل ادامه باشد:

| جدول | مسئولیت |
|---|---|
| `module_versions` | snapshot نسخه، Core constraint، Manifest checksum و وضعیت انتشار |
| `module_dependencies` | وابستگی required/optional/conflicts هر نسخه |
| `industry_modules` | ماژول‌های required/recommended/optional هر صنف و default activation |
| `industry_capabilities` | قابلیت‌های دامنه‌ای هر صنف و وضعیت planned/available/deprecated |
| `module_capabilities` | اتصال ماژول به capability با نقش provides/extends/requires |
| `tenant_module_settings` | تنظیمات هر ماژول در سطح Tenant و override اختیاری در سطح Branch، همراه version و audit |
| `module_permissions` | مجوزهای متعلق/موردنیاز ماژول |
| `module_entitlements` | entitlementهای لازم برای فعال‌سازی ماژول |

همچنین `product_modules` دارای version constraint، enabled flag و config JSON می‌شود.

هیچ جدول موجود SaaS Core حذف نشده است. Migration فقط additive است و داده موجود را پاک یا بازنویسی نمی‌کند. `database.sql` نیز به‌عنوان schema کامل canonical هم‌زمان به‌روز شده است؛ این فایل همچنان destructive است و روی دیتابیس واقعی import نمی‌شود.

## ۸. ترکیب Product و فعال‌سازی

ترکیب مؤثر محصول از دو منبع تشکیل می‌شود:

1. ماژول‌های متصل‌شده مستقیم به Product در `product_modules`.
2. ماژول‌های صنف که `required` یا `enabled_by_default` هستند.

سپس dependencyهای required به شکل transitive resolve می‌شوند. نتیجه اعتبارسنجی شامل `valid`، فهرست ماژول‌های resolved و خطاهای دقیق است.

Product فقط وقتی قابل انتشار است که:
- Industry منتشر شده باشد.
- ترکیب ماژول‌ها معتبر باشد.
- تمام ماژول‌های resolved منتشر شده باشند.
- ماژول required خاموش یا ناسازگار وجود نداشته باشد.

خاموش کردن ماژول فقط دسترسی به قابلیت را می‌بندد؛ حذف داده یا migration معکوس خودکار انجام نمی‌شود. ترتیب تنظیمات از مقدار پیش‌فرض Product در `product_modules.config_json` شروع می‌شود، سپس تنظیمات Tenant در `tenant_module_settings` آن را override می‌کند؛ تنظیمات شعبه فقط برای ماژول‌هایی که `branch_scoped=true` دارند قابل override است و در نبود override از مقدار Tenant استفاده می‌شود. ذخیره تنظیمات باید پس از authorization مجوز مدیریتی ماژول انجام شود.

## ۹. Permission و Entitlement

- Permissionهای Manifest در `permissions` و `module_permissions` ثبت می‌شوند؛ ثبت Permission به معنی اعطای آن به همه نقش‌ها نیست.
- Entitlementهای Manifest در `features` و `module_entitlements` ثبت می‌شوند.
- `ModuleAccessService` در Backend ابتدا Product context و ترکیب ماژول را بررسی می‌کند، سپس فقط entitlementهای ماژول درخواستی و dependencyهای required آن را ارزیابی می‌کند؛ یک ماژول optional نباید دسترسی به ماژول مستقل دیگری را مسدود کند.
- entitlement متصل به capability نیز مستقل از entitlementهای Manifest بررسی می‌شود.
- `requirePermission()` علاوه بر فعال بودن ماژول، بررسی می‌کند permission واقعاً توسط همان ماژول اعلام شده باشد و سپس AuthorizationService آن را در نقش کاربر enforce می‌کند.
- quotaهایی مانند تعداد کاربر/شعبه/رزرو باید با `EntitlementService::limit()` در عملیات دامنه enforce شوند؛ entitlementهای فهرست Manifest در نسخه اول boolean gate هستند.
- UI یا Navigation در آینده فقط بازتاب این تصمیم‌هاست و جایگزین authorization سمت سرور نیست.

## ۱۰. APIهای مدیریتی افزوده‌شده

همه endpointهای `/platform/*` با بررسی `Auth::isSuperAdmin()` و CSRF محافظت می‌شوند:

- `GET /platform/industries`: فهرست صنف‌های قابل مدیریت، شامل موارد development/testing.
- `GET /platform/products?industry={slug}`: فهرست محصولات قابل مدیریت با فیلتر اختیاری صنف.
- `GET /platform/modules`: فهرست ماژول‌ها و Manifest ثبت‌شده.
- `GET /platform/modules/{id}/versions`: تاریخچه نسخه‌های immutable، Core constraint و checksum.
- `POST /platform/modules`: ثبت/نسخه‌دهی ماژول و Manifest.
- `POST /platform/products/{id}/modules`: اتصال ماژول به محصول، constraint نسخه، required/enabled و config.
- `POST /platform/products/{id}/modules/{moduleId}/detach`: جداکردن ماژول optional؛ required module قابل جداکردن نیست و composition محصول منتشرشده بعد از تغییر دوباره اعتبارسنجی می‌شود.
- `POST /platform/industries/{id}/modules`: تعریف requirement صنفی و default activation.
- `POST /platform/industries/{id}/capabilities`: تغییر وضعیت capabilityهای ثبت‌شده؛ تبدیل به available فقط با provider منتشرشده مجاز است.
- `POST /platform/industries/{id}/capability-entitlement`: اتصال capability صنفی به Feature/Entitlement.

تنظیمات Tenant/Branch از طریق `TenantModuleSettingsService` و APIهای زیر انجام می‌شود. Product ID صریحاً در مسیر قرار دارد تا Product context با Tenant اشتباه نشود؛ Branch ID اختیاری است و TenantContext مالکیت Tenant و scope شعبه را بررسی می‌کند:
- `GET /tenant/products/{productId}/modules/{slug}/settings`
- `PUT /tenant/products/{productId}/modules/{slug}/settings` (نیازمند CSRF و مجوز `settings.manage`)
- `GET /platform/industries/{id}/capabilities`: مشاهده capabilityهای صنف.
- `GET /platform/industries/{id}/modules`: مشاهده ماژول‌های صنف و requirement/default activation.
- `GET /platform/products/{id}/modules/validate`: اعتبارسنجی composition محصول.
- `POST /platform/registry/{entity}/{id}/status`: تغییر وضعیت Industry/Product/Module با gate انتشار محصول.

کاتالوگ عمومی فقط capabilityهای `available` را نشان می‌دهد؛ capabilityهای `planned` به‌عنوان قابلیت آماده به مشتری نمایش داده نمی‌شوند.

## ۱۱. تست‌ها و معیار پذیرش فنی

Integration test فاز سه این موارد را پوشش می‌دهد:
- ثبت ماژول Shared و Industry.
- ثبت snapshot نسخه و checksum.
- ثبت Permission و Entitlement ماژول.
- اتصال capability صنفی به ماژول.
- resolve شدن dependency اجباری به‌صورت transitive.
- رد کردن ماژول صنفی در Product نامرتبط.
- رد Manifest دارای کلید اجرایی ناشناخته.
- رد constraint نسخه ناسازگار.
- شناسایی conflict با dependency transitive.
- شناسایی چرخه وابستگی.
- جلوگیری از انتشار ماژول با dependency اجباری منتشرنشده یا dependency cycle.
- رد سازگاری Core نامعتبر.
- انتشار ترتیب‌دار Module/Industry/Product.
- enforce شدن entitlement ماژول، dependency اجباری و capability در backend.
- مستقل ماندن entitlement ماژول‌های optional از یکدیگر.
- اولویت Product/Tenant/Branch settings و عدم نشت تنظیمات بین دو Tenant.

CI باید روی PHP 8.1، MySQL 8 و MariaDB 10.11 اجرا شود. اجرای CI به معنی اجرای Migration روی دیتابیس واقعی نیست.

## ۱۲. موارد خارج از محدوده و وابستگی به فازهای بعد

- فاز دو: اتصال واقعی pages/widgets/navigation به Dashboard Engine.
- فاز چهار: پیاده‌سازی واقعی گردش‌کارهای هر صنف، API و صفحات تخصصی و تست پذیرش.
- فاز پنج: فروش، Provisioning، پرداخت و SSO.
- فاز شش: بازبینی امنیتی مستقل، browser E2E، backup/restore و آماده‌سازی Production.

## ۱۳. تصمیم‌های محصولی که نیاز به تأیید مالک دارند

این موارد عمداً با حدس نهایی نشده‌اند:
1. انتخاب دو محصول پایلوت برای اعتبارسنجی end-to-end؛ پیشنهاد فنی می‌تواند رستوران و سالن یا آموزشگاه باشد، اما اولویت تجاری باید جداگانه تأیید شود.
2. تعیین اینکه کدام ماژول برای هر صنف واقعاً required، recommended یا optional است؛ seed فعلی فقط capabilityهای planned را ثبت کرده و ادعای نهایی درباره ترکیب ماژول‌ها ندارد.
3. تعیین سیاست داده حساس برای Clinic و Veterinary، شامل نقش‌های مجاز، audit، retention و دسترسی اضطراری.
4. تعیین مرز دقیق Customer/Patient/Student/Guest و تصمیم درباره Directory مشترک یا مدل‌های مستقل.
5. تعیین قواعد مالی تخصصی مثل بیعانه، کمیسیون، اقساط، refund و تسویه.

## ۱۴. Definition of Done فاز سه

فاز سه فقط پس از این موارد قابل Accepted شدن است:
- Migration 002 روی MySQL و MariaDB در CI موفق شود.
- نصب canonical database.sql دو بار پیاپی روی هر دو موتور موفق شود.
- تست Integration فاز سه و تست‌های قبلی SaaS Core سبز باشند.
- بررسی کد و SQL نشان دهد هیچ dynamic code execution از Manifest یا config وجود ندارد.
- نسخه‌ها immutable و dependency graph قابل اعتبارسنجی باشد.
- Product publication gate و backend module access تست شده باشد.
- PR توسط مالک محصول بازبینی شود؛ Merge بدون اجازه صریح انجام نمی‌شود.
- اجرای Staging/Production migration، browser E2E و security review مستقل به‌عنوان gateهای بعدی باقی می‌مانند.
