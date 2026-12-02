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

## Production gates
- migration روی clone و بررسی row counts و orphan consistency
- تست tenant A/B، branch scope، role permission و entitlement با MySQL/MariaDB واقعی
- اتصال Auth/login فعلی به انتخاب Tenant context و Membership
- review مستقل امنیتی و browser E2E
- تأیید سیاست حذف/نگهداری داده و قواعد تجاری


## اجرای migration
پیش‌فرض `php bin/migrate.php` فقط dry-run است. اجرای واقعی نیازمند `--apply` و دو متغیر محیطی `MIGRATIONS_ENABLED=1` و `MIGRATIONS_BACKUP_CONFIRMED=1` است. در production علاوه بر آن `MIGRATIONS_ALLOW_PRODUCTION=1` لازم است. اجرای migration در این توسعه انجام نشده است. به علت implicit commit در DDL، شکست نیمه‌راه ممکن است نیازمند repair دستی باشد.
