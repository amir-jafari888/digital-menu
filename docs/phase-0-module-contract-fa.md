# قرارداد ماژول‌های منوچی — فاز صفر

> وضعیت: قرارداد معماری پیشنهادی برای Modular Monolith؛ هنوز interface اجرایی یا autoloader جدید پیاده‌سازی نشده است.

## 1. هدف

هر SaaS صنفی باید بتواند قابلیت‌های تخصصی خودش را عرضه کند، بدون اینکه هسته مرکزی پر از شرط‌های صنفی شود. ماژول واحد مالکیت یک دامنه کسب‌وکار است؛ نه صرفاً یک پوشه UI.

## 2. لایه‌ها و مالکیت

| لایه | مالکیت |
|---|---|
| Core | Identity، Tenant context، authorization، registry، config، event contracts |
| Shared modules | قابلیت‌های واقعاً مشترک با مرز دامنه روشن |
| Industry modules | مدل، قواعد، workflow، API، permission و UI تخصصی |
| Dashboard Engine | Shell، navigation، layout، page/widget registry و theme |
| Infrastructure | DB، cache، queue، storage، mail، logging |

Industry module نباید مستقیماً جداول/کلاس‌های ماژول دیگر را دستکاری کند. ارتباط از طریق interface/service/event قراردادشده باشد.

## 3. ساختار پیشنهادی

```text
app/
  Core/
  Contracts/
  Modules/
    Restaurant/
      module.php
      Routes/
      Controllers/
      Services/
      Models/
      Policies/
      Entitlements/
      Database/
      Views/
      Tests/
    Education/
      module.php
      Routes/
      Controllers/
      Services/
      Models/
      Policies/
      Entitlements/
      Database/
      Views/
      Tests/
  Shared/
    Files/
    Notifications/
    Reporting/
    Calendar/
```

این ساختار هدف است؛ نباید پیش از وجود دو یا چند ماژول واقعی، پوشه‌های خالی و abstractionهای غیرضروری انباشته شوند.

## 4. Manifest ماژول

هر ماژول metadata معتبر و نسخه‌دار ارائه می‌کند:

```php
return [
    'id' => 'industry.restaurant',
    'version' => '1.0.0',
    'compatibility' => [
        'core' => '^1.0',
    ],
    'industry' => 'restaurant',
    'routes' => 'Routes/api.php',
    'permissions' => [
        'restaurant.orders.view',
        'restaurant.orders.manage',
    ],
    'entitlements' => [
        'restaurant.qr_menu',
        'restaurant.table_orders',
    ],
];
```

Manifest صرفاً نمونه قرارداد است و به معنی وجود این شناسه‌ها در محصول فعلی نیست.

## 5. چرخه عمر Registry

1. Discover: خواندن manifestهای ماژول‌های ثبت‌شده از sourceهای مورد اعتماد.
2. Validate: بررسی schema، شناسه یکتا، نسخه و وابستگی.
3. Register: ثبت route، permission، entitlement و navigation metadata.
4. Resolve: انتخاب ماژول‌های فعال بر اساس Product/Industry و وضعیت انتشار.
5. Authorize: بررسی Tenant context، subscription، entitlement و permission در هر درخواست.
6. Execute: اجرای handler ثبت‌شده.
7. Observe: ثبت خطا، زمان اجرا و رخدادهای audit.

Config دیتابیسی نمی‌تواند PHP دلخواه، SQL، include path یا URL اجرایی معرفی کند. فقط شناسه component/handler از registry مورد اعتماد قابل انتخاب است.

## 6. قرارداد حداقلی ماژول

هر ماژول فعال باید این موارد را اعلام کند:

- شناسه پایدار و نسخه semantic.
- نسخه‌های سازگار Core.
- Industry/Productهای پشتیبانی‌شده.
- سرویس‌ها و مدل‌های تحت مالکیت.
- routeها و middlewareهای مورد نیاز.
- permissionها و entitlementهای مورد نیاز.
- navigation/page/widgetهای ثبت‌شده.
- migrationهای افزایشی و روش rollback/forward-fix.
- eventهای منتشرشده و مصرف‌شده.
- تست‌های unit، integration، contract و tenant isolation.

## 7. قرارداد ارتباط بین ماژول‌ها

- فراخوانی هم‌زمان از interfaceهای کوچک و typed انجام شود.
- eventها نام‌دار، versioned و دارای payload schema باشند.
- event consumer باید idempotent باشد.
- ماژول نباید از جدول داخلی ماژول دیگر query مستقیم بزند.
- تراکنش DB فقط در مرز service/domain operation تعریف شود؛ event خارجی بعد از commit یا با outbox منتشر شود.
- dependency cycle بین ماژول‌ها ممنوع است.

## 8. Dashboard Engine و UI

Dashboard Engine مالک shell و composition است، نه منطق دامنه.

- navigation فقط از metadata ثبت‌شده ماژول ساخته شود.
- visibility آیتم منو برای UX است؛ مجوز در Backend دوباره بررسی می‌شود.
- widget/page فقط componentهای ثبت‌شده را می‌توانند انتخاب کنند.
- داده widget از service/API همان ماژول می‌آید.
- تنظیمات layout دارای schema_version و validation هستند.
- ماژول تخصصی می‌تواند صفحه اختصاصی پیچیده داشته باشد؛ لازم نیست همه UIها config-driven شوند.

## 9. تست و معیار پذیرش ماژول

- ماژول غیرفعال route/page قابل دسترسی نداشته باشد.
- نسخه ناسازگار Core در startup رد شود.
- permission و entitlement در Backend enforce شوند.
- Tenant A به داده Tenant B دسترسی نداشته باشد.
- حذف/غیرفعال‌سازی ماژول داده را بی‌اجازه حذف نکند.
- migration ماژول در DB آزمایشی از نسخه قبلی قابل ارتقا و rollback/forward-fix باشد.
- تست contract manifest و route registry اجرا شود.

## 10. تصمیم‌های باز

- registry ماژول‌ها در نسخه اول کاملاً کد-محور باشد یا metadata فعال‌سازی در DB نگهداری شود؟
- آیا هر Industry یک Product مستقل است یا یک Industry می‌تواند چند Product داشته باشد؟
- ماژول‌ها قابلیت نصب/حذف runtime دارند یا فقط در deploy فعال می‌شوند؟
- version compatibility در شروع با constraint ساده نگهداری شود یا dependency solver لازم است؟

پیشنهاد اولیه: در شروع registry کد-محور و deploy-time باشد؛ runtime plugin loading و dependency solver برای این مقیاس اولیه پیچیدگی غیرضروری ایجاد می‌کند.
