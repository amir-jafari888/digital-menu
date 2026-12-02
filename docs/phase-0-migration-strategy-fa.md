# برنامه مهاجرت دیتابیس منوچی — فاز صفر

> وضعیت: برنامه اجرایی مرحله‌بندی‌شده؛ هیچ migration در این سند اجرا نشده است.
> مرجع Schema: `database.sql`؛ اجرای مستقیم آن روی DB دارای داده واقعی ممنوع است.

## 1. اصول غیرقابل مذاکره

- هر تغییر DDL در migration شماره‌دار و در `database.sql` کامل منعکس شود.
- هیچ DROP/rename ستون یا جدول در rollout اولیه انجام نشود.
- قبل از migration از DB backup سازگار و قابل بازیابی تهیه شود.
- ابتدا روی clone از DB واقعی یا fixture مصنوعی آزمایش شود.
- migration باید با نسخه فعلی برنامه و نسخه مقصد در rollout قابل همزیستی باشد.
- برای تغییرات غیرقابل rollback، forward-fix و restore plan مستند شود.
- هیچ‌گاه از روی GitHub فرض نکنیم داده واقعی خالی است.

## 2. پیش‌نیازهای محیطی

پیش از هر migration واقعی باید ثبت شود:
- نسخه دقیق MySQL/MariaDB و SQL mode.
- تعداد و حجم رکورد هر جدول.
- charset/collation.
- foreign_key_checks و engine.
- lock/maintenance window قابل قبول.
- محل backup و آزمون restore.
- نسخه برنامه‌ای که هم‌زمان deploy می‌شود.

## 3. فازهای مهاجرت پیشنهادی

### M0 — Snapshot و baseline

- backup کامل schema + data.
- dump فقط خواندنی برای تحلیل؛ حذف یا mask داده شخصی برای محیط تست.
- اجرای consistency queries برای orphan و mismatchهای tenant.
- ثبت checksum/row counts و نسخه migration فعلی.

### M1 — افزودن کاتالوگ صنف و محصول

افزودن جداول جدید، بدون حذف `tenants.category` یا تغییر رفتار برنامه فعلی:
- industries
- products
- modules
- product_modules

seed اولیه با slug پایدار و status پیش‌فرض `development`؛ انتشار عمومی جداگانه انجام می‌شود.

### M2 — Membership

- افزودن `tenant_memberships` با unique مناسب برای user/tenant.
- backfill از `users.tenant_id` فقط برای userهای دارای tenant_id.
- super_admin بدون tenant membership باقی می‌ماند، مگر policy مستقل برای عضویت مدیریتی تعریف شود.
- مقایسه تعداد userهای قدیم با membershipهای backfill شده.
- خواندن قدیم و جدید در حالت shadow، بدون تغییر authorization، تا نتایج یکسان شوند.

### M3 — Branch و scope

فقط پس از تصمیم دامنه‌ای:
- افزودن branches.
- تعیین اینکه کدام resourceها branch-scoped هستند.
- ایجاد default branch فقط اگر رفتار محصول آن را لازم بداند.
- backfill رکوردهای فعلی با mapping قابل بازبینی.
- عدم تولید شعبه مصنوعی صرفاً برای رفع null.

### M4 — Feature و Entitlement

افزودن:
- features
- plan_entitlements
- subscription_entitlements یا snapshot/version reference
- subscription history/items در صورت تأیید چندمحصولی بودن

قواعد فعلی Plan و Subscription تا زمان parity حفظ شوند. entitlement engine ابتدا در shadow mode خروجی بدهد و با رفتار legacy مقایسه شود.

### M5 — Cutover

- فعال‌سازی per environment/tenant با feature flag.
- مقایسه نتیجه authorization و plan limits قدیم/جدید.
- canary روی Tenant آزمایشی.
- مانیتورینگ error، latency و denied access.
- rollback به reader قدیم در صورت اختلاف؛ داده جدید حذف نشود.

### M6 — حذف legacy (بعد از دوره پایداری)

فقط در migration جداگانه و بعد از اثبات عدم استفاده:
- حذف `users.tenant_id` یا `tenants.category` در صورت جایگزینی کامل.
- حذف ستون‌ها و مسیرهای legacy پس از backup، deployment compatibility و تأیید مالک محصول.

## 4. Tenant consistency checks

نمونه queryهای بررسی؛ باید روی clone/DB فقط‌خواندنی اجرا شوند:

```sql
-- Order references a menu from another tenant
SELECT o.id, o.tenant_id, m.tenant_id AS menu_tenant_id
FROM orders o
JOIN menus m ON m.id = o.menu_id
WHERE o.tenant_id <> m.tenant_id;

-- Order references a table from another tenant
SELECT o.id, o.tenant_id, t.tenant_id AS table_tenant_id
FROM orders o
JOIN dining_tables t ON t.id = o.table_id
WHERE o.tenant_id <> t.tenant_id;

-- Product references a category from another tenant
SELECT p.id, p.tenant_id, c.tenant_id AS category_tenant_id
FROM products p
JOIN categories c ON c.id = p.category_id
WHERE p.tenant_id <> c.tenant_id;

-- Loyalty transaction customer tenant mismatch
SELECT lt.id, lt.tenant_id, c.tenant_id AS customer_tenant_id
FROM loyalty_transactions lt
JOIN customers c ON c.id = lt.customer_id
WHERE lt.tenant_id <> c.tenant_id;
```

وجود ردیف خروجی یعنی داده ناسازگار است و باید قبل از cutover تعیین تکلیف شود؛ اصلاح خودکار یا حذف داده مجاز نیست.

## 5. قالب migration

هر migration باید شامل این اطلاعات باشد:
- شناسه ترتیبی و نام.
- نسخه مبدأ و مقصد.
- پیش‌شرط‌ها و lock impact.
- DDL/DML افزایشی.
- idempotency یا جدول ثبت migration.
- post-checkها و invariantها.
- rollback یا forward-fix.
- مدت اجرای اندازه‌گیری‌شده روی حجم مشابه production.

## 6. Rollback و بازیابی

- rollback schema برای تغییر additive معمولاً ممکن است؛ اما rollback داده بعد از نوشتن برنامه جدید لزوماً امن نیست.
- پیش از cutover، مسیر برگشت به reader قبلی نگه داشته شود.
- بعد از dual-write، reconciliation و replay plan لازم است.
- اگر restore کامل لازم شود، restore فقط با snapshot تأییدشده و در maintenance window انجام شود.
- backup بدون آزمون restore، backup قابل اتکا محسوب نمی‌شود.

## 7. وضعیت فعلی

هیچ migration اجرایی ساخته یا اجرا نشده است؛ زیرا تصمیم‌های Tenant/Product cardinality، branch scope، entitlement versioning و دسترسی به DB clone هنوز نهایی/در دسترس نیستند. ساخت DDL پیش از این تصمیم‌ها ریسک ایجاد schema اشتباه و migration پرهزینه دارد.
