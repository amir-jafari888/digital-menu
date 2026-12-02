# فاز یک — SaaS Core

## تصمیم‌های نسخه اول
- هر Tenant یک صنف اصلی دارد؛ اشتراک به محصول متصل است و مدل چندمحصولی قابل توسعه می‌ماند.
- Membership رابطه مستقل User و Tenant است؛ super_admin عضویت ساختگی نمی‌گیرد.
- Branch اختیاری است؛ برای Tenantهای قدیمی شعبه خودکار ساخته نمی‌شود.
- Role/Permission مجوز عملیاتی است و Entitlement حق تجاری استفاده از قابلیت.
- وضعیت Product/Industry به‌صورت پیش‌فرض development است؛ انتشار عمومی تصمیم جداگانه می‌خواهد.
- پرداخت درگاه، SSO/OIDC و usage-based billing خارج از این فازند.

## اجزا
Industry/Product/Module catalog، memberships، roles/permissions، branch scopes، tenant context، entitlement snapshots، subscription history و سرویس‌های Tenant/Membership/Branch/Catalog/Authorization/Entitlement/Subscription.

## Migration
database/migrations/001_saas_core.sql افزایشی است و باید فقط روی DB تست/استیجینگ پس از backup اجرا شود. DDL در MySQL/MariaDB عموماً implicit commit دارد؛ rollback تراکنشی تضمین نمی‌شود. ستون‌های legacy حفظ می‌شوند و Membership از users.tenant_id backfill می‌شود.

## شواهد اجرا و تست
- GitHub Actions run `46929077418` روی commit `84715b2f907433ebfc59458387854932193efc5e` موفق شد.
- PHP 8.1 lint و SaaS Core smoke test موفق شدند.
- Migration افزایشی از Schema شاخه `main` روی MySQL 8.0 و MariaDB 10.11 اجرا شد.
- Backfill تعداد Tenant/Plan/Subscription و Membershipها بررسی شد.
- Integration test جداسازی Tenant، branch scope، role permission، custom role، محدودیت آخرین Owner، سازگاری صنف/محصول، entitlement snapshot و انتخاب چند Tenant در Auth را بررسی کرد.
- نصب کامل `database.sql` در هر دو موتور دیتابیس دو بار پیاپی آزمایش شد.

## Production gates
- اجرای Migration روی clone واقعی Staging پس از Backup و بررسی row counts، orphanها و rollback/repair plan؛ هیچ دیتابیس واقعی پروژه در این فاز تغییر نکرده است.
- browser E2E روی جریان login، انتخاب Tenant، نقش‌ها و داشبورد؛ این تست در محیط مرورگر واقعی اجرا نشده است.
- بازبینی امنیتی مستقل و تست هم‌زمانی/بار.
- تأیید سیاست نهایی داده، نقش‌های قابل واگذاری، وضعیت انتشار محصولات و قواعد تجاری.
- secrets، backup/restore، HTTPS، logging و monitoring پیش از Production.


## اجرای migration
پیش‌فرض `php bin/migrate.php` فقط dry-run است. اجرای واقعی نیازمند `--apply` و دو متغیر محیطی `MIGRATIONS_ENABLED=1` و `MIGRATIONS_BACKUP_CONFIRMED=1` است. در production علاوه بر آن `MIGRATIONS_ALLOW_PRODUCTION=1` لازم است. اجرای migration روی دیتابیس واقعی Development/Staging/Production اجرا نشده است؛ اجرای موفق CI فقط روی دیتابیس‌های disposable انجام شده است. به علت implicit commit در DDL، شکست نیمه‌راه ممکن است نیازمند repair دستی باشد.


## APIهای افزوده‌شده
- هویت و context: `GET /auth/tenants`, `POST /auth/tenant-context`, `POST /auth/tenant-context/clear`
- onboarding و کاتالوگ عمومی: `POST /tenants`, `GET /catalog/industries`, `GET /catalog/products`, `GET /catalog/plans`
- اعضا و شعب: `GET/POST /tenant/members`, `POST /tenant/members/{id}/revoke`, `GET/POST /tenant/branches`, و branch scope endpoints
- اشتراک: `GET/POST /tenant/subscription`, `POST /tenant/subscription/{id}/cancel`
- عملیات مدیر پلتفرم: ثبت Industry/Product/Module/Feature/Plan، اتصال Module به Product، به‌روزرسانی Plan، انتشار وضعیت‌ها و مدیریت Entitlementها
- تمام endpointهای تغییردهنده state به CSRF و permission/context مناسب نیاز دارند.

کاتالوگ پایه ۲۱ صنف موجود در ماتریس فاز صفر را با وضعیت development ثبت می‌کند؛ ثبت در Registry به معنی انتشار یا تأیید تجاری نیست.


**نام‌گذاری Schema:** جدول کاتالوگ SaaS با نام `saas_products` ساخته شده تا با جدول `products` موجود که آیتم‌های منوی رستوران را نگه می‌دارد تداخل نداشته باشد.
