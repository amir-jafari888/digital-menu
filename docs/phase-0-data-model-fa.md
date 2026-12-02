# مدل داده منوچی — وضع موجود و مدل هدف

> سند فاز صفر؛ مدل هدف مفهومی است و تا زمان بررسی داده واقعی و سناریوهای محصول، مجوز اجرای migration محسوب نمی‌شود.

## 1. وضع موجود

Schema فعلی شامل ۲۳ جدول و ۳۳ کلید خارجی است. جدول‌های اصلی به این شکل گروه‌بندی می‌شوند:

- پلتفرم: `plans`, `tenants`, `users`, `subscriptions`, `payments`, `audit_logs`, `settings`.
- کاتالوگ و سفارش: `menus`, `categories`, `products`, `dining_tables`, `orders`, `order_items`.
- مشتری و وفاداری: `customers`, `loyalty_transactions`, `rewards`, `reward_redemptions`.
- تبلیغات: `ad_campaigns`, `ad_events`.
- امنیت/زیرساخت: `rate_limits`, `login_attempts`, `uploaded_files`, `contact_messages`.

### ERD خلاصه فعلی

```mermaid
erDiagram
    PLANS ||--o{ TENANTS : default_plan
    PLANS ||--o{ SUBSCRIPTIONS : priced_plan
    TENANTS ||--o{ USERS : owns_current_users
    TENANTS ||--o{ MENUS : owns
    TENANTS ||--o{ CATEGORIES : owns
    TENANTS ||--o{ PRODUCTS : owns
    TENANTS ||--o{ DINING_TABLES : owns
    TENANTS ||--o{ CUSTOMERS : owns
    TENANTS ||--o{ ORDERS : owns
    TENANTS ||--o{ SUBSCRIPTIONS : subscribes
    TENANTS ||--o{ PAYMENTS : pays
    TENANTS ||--o{ AD_CAMPAIGNS : runs
    TENANTS ||--o{ REWARDS : offers
    TENANTS ||--o{ AUDIT_LOGS : scoped
    TENANTS ||--o{ UPLOADED_FILES : owns
    MENUS ||--o{ CATEGORIES : contains
    CATEGORIES ||--o{ PRODUCTS : classifies
    MENUS ||--o{ ORDERS : source
    DINING_TABLES ||--o{ ORDERS : serves
    CUSTOMERS ||--o{ ORDERS : places
    ORDERS ||--o{ ORDER_ITEMS : contains
    PRODUCTS o|--o{ ORDER_ITEMS : snapshots
    CUSTOMERS ||--o{ LOYALTY_TRANSACTIONS : earns
    ORDERS o|--o{ LOYALTY_TRANSACTIONS : triggers
    REWARDS ||--o{ REWARD_REDEMPTIONS : redeemed
    CUSTOMERS ||--o{ REWARD_REDEMPTIONS : redeems
    AD_CAMPAIGNS ||--o{ AD_EVENTS : tracks
    SUBSCRIPTIONS o|--o{ PAYMENTS : paid_by
    USERS o|--o{ AUDIT_LOGS : actor
    USERS o|--o{ UPLOADED_FILES : uploader
```

### نکات مهم Schema فعلی

- `users.tenant_id` رابطه مستقیم و حداکثر یک Tenant را مدل می‌کند؛ Membership مستقل وجود ندارد.
- `tenants.category` یک ENUM محدود است و Registry صنفی توسعه‌پذیر نیست.
- Branch entity وجود ندارد.
- `plans` جدول عمومی است و `features` JSON دارد؛ Feature و Entitlement نرمال‌شده و قابل ارزیابی وجود ندارد.
- Subscription مستقیماً به Plan متصل است و Plan در سطح صنف/محصول scope نشده است.
- `orders`، `products` و `categories` هم tenant_id و هم رابطه‌های دیگر دارند؛ در فاز صفر باید سازگاری tenant در روابط مرکب (مثلاً محصول/دسته/سفارش) به‌صورت invariant تست شود، نه فقط FKهای تک‌ستونی.

## 2. واژه‌نامه دامنه پیشنهادی

| واژه | تعریف |
|---|---|
| User | شخصی که هویت و روش ورود دارد |
| Tenant | کسب‌وکار/سازمانی که از محصول منوچی استفاده می‌کند |
| Membership | رابطه فعال یا غیرفعال یک User با Tenant |
| Branch | واحد عملیاتی متعلق به Tenant با scope مستقل در صورت نیاز |
| Industry | طبقه‌بندی صنفی Tenant یا محصول |
| Product | SaaS قابل عرضه در کاتالوگ منوچی |
| Module | واحد قابل ثبت و فعال‌سازی از منطق/صفحه/API |
| Feature | قابلیت پایدار با شناسه فنی |
| Entitlement | حق استفاده از Feature یا مقدار Limit اعطاشده به Subscription |
| Plan | بسته تجاری نسخه‌دار برای یک Product/Industry |
| Subscription | قرارداد زمانی Tenant برای یک Product و Plan |
| Role | مجموعه‌ای از مجوزهای عملیاتی |
| Permission/Ability | مجوز انجام یک عملیات مشخص |
| Scope | محدوده داده‌ای مجاز، مانند Tenant یا Branch |
| Audit Event | رخداد حساس با actor، context و زمان |

## 3. مدل هدف مفهومی

این نمودار فقط روابط سطح بالا را نشان می‌دهد. جزئیات جداول، cardinality نهایی و قواعد unique/index بعد از پاسخ به سؤال‌های دامنه‌ای تثبیت می‌شوند.

```mermaid
erDiagram
    USERS ||--o{ TENANT_MEMBERSHIPS : joins
    TENANTS ||--o{ TENANT_MEMBERSHIPS : has
    TENANTS ||--o{ BRANCHES : contains
    TENANT_MEMBERSHIPS ||--o{ MEMBERSHIP_BRANCH_SCOPES : scoped
    BRANCHES ||--o{ MEMBERSHIP_BRANCH_SCOPES : grants
    INDUSTRIES ||--o{ PRODUCTS : classifies
    PRODUCTS ||--o{ PRODUCT_MODULES : composes
    MODULES ||--o{ PRODUCT_MODULES : registered
    PRODUCTS ||--o{ PLANS : offers
    PLANS ||--o{ PLAN_ENTITLEMENTS : grants
    FEATURES ||--o{ PLAN_ENTITLEMENTS : defined
    TENANTS ||--o{ SUBSCRIPTIONS : subscribes
    PRODUCTS ||--o{ SUBSCRIPTIONS : product
    PLANS ||--o{ SUBSCRIPTIONS : selected
    SUBSCRIPTIONS ||--o{ SUBSCRIPTION_ENTITLEMENTS : snapshots
    FEATURES ||--o{ SUBSCRIPTION_ENTITLEMENTS : resolved
    TENANTS ||--o{ AUDIT_EVENTS : records
    USERS o|--o{ AUDIT_EVENTS : acts
```

## 4. قواعد داده‌ای هدف

1. User و Tenant مستقل‌اند؛ عضویت از جدول Membership مدیریت می‌شود.
2. هر جدول متعلق به Tenant باید مالکیت Tenant را صریح داشته باشد یا از رابطه‌ای با invariant اثبات‌پذیر به آن برسد.
3. برای روابط بین دو رکورد tenant-owned، صرف وجود FK به ID کافی نیست؛ tenant consistency باید با composite FK در صورت سازگاری MySQL، یا با سرویس/constraintهای قابل تست تضمین شود.
4. Branch متعلق به Tenant است؛ هر رکورد شعبه‌محور باید tenant_id و branch_id سازگار داشته باشد.
5. Product، Industry و Module کاتالوگ پلتفرم‌اند و نباید به Tenant خاص وابسته شوند.
6. Plan باید به Product/Industry و نسخه قیمت/قواعد خود متصل باشد.
7. Subscription باید snapshot entitlementهای مؤثر یا نسخه/ارجاعی پایدار به قواعد زمان خرید داشته باشد تا تغییر کاتالوگ، دسترسی قرارداد جاری را ناخواسته تغییر ندهد.
8. Role/Permission دسترسی عملیاتی را تعیین می‌کند؛ Entitlement حق استفاده تجاری از قابلیت را. تصمیم نهایی هر عملیات ترکیب این دو با tenant/branch scope است.
9. حذف User نباید با حذف Tenant یا Membership خلط شود. سیاست حذف/آرشیو و نگهداری audit باید مستقل باشد.
10. اطلاعات حساس صنف‌هایی مانند کلینیک و دامپزشکی به سیاست‌های نگهداری، دسترسی و audit سخت‌گیرانه‌تر نیاز دارند.

## 5. مواردی که قبل از DDL نهایی باید حل شوند

- Tenant در نسخه اول دقیقاً یک Industry دارد یا چند Industry/Product؟
- Subscription به Tenant تعلق می‌گیرد یا به Tenant + Product؟
- Branch در همه صنف‌ها لازم است یا فقط برای ماژول‌هایی که resource multi-location دارند؟
- آیا نقش‌ها روی Membership ذخیره می‌شوند یا نقش‌های متعدد در هر شعبه لازم است؟
- داده مشتری مشترک بین محصولات است یا هر Product دفترچه مخاطب خودش را دارد؟
- entitlementها فقط feature flag/limit هستند یا usage-based billing هم در دامنه نسخه اول است؟
- مدل حذف Tenant، User، Membership و Branch چه retention policy دارد؟
- FKهای مرکب tenant consistency را چطور در MySQL/MariaDB نسخه هدف enforce کنیم؟

## 6. مهاجرت از Schema فعلی

هیچ migration اجرایی در این سند تعریف نشده است. مسیر پیشنهادی بعد از پاسخ به پرسش‌های بالا:

1. افزودن جداول جدید به‌صورت additive؛ بدون حذف `users.tenant_id` یا `tenants.category` در گام اول.
2. backfill کردن Membership از `users.tenant_id` فعلی.
3. backfill کردن Industry از `tenants.category` فعلی با mapping مستند و گزارش موارد نامعتبر.
4. افزودن Branch پیش‌فرض فقط اگر تصمیم دامنه‌ای نیاز آن را تأیید کند؛ ایجاد شعبه مصنوعی صرفاً برای پرکردن schema مجاز نیست.
5. تبدیل پلن‌های فعلی به Product/Plan/Entitlement با mapping صریح و ثبت مواردی که معادل مستقیم ندارند.
6. اجرای consistency checks و تست‌های tenant isolation روی داده کپی‌شده.
7. تغییر خواندن/نوشتن برنامه به مدل جدید در مراحل کوچک.
8. حذف ستون‌های قدیمی فقط در migration جداگانه، پس از اثبات عدم استفاده و داشتن rollback/restore plan.

**هشدار:** `database.sql` فعلی ۲۳ جدول را DROP و دوباره CREATE می‌کند. این فایل مرجع کامل Schema است و migration عملیاتی نیست. هر DDL جدید باید هم در migration غیرمخرب و هم در نسخه کامل `database.sql` منعکس شود.
