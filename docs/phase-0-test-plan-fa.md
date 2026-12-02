# برنامه تست فاز صفر منوچی

> وضعیت اجرا: Test plan ثبت شده؛ اجرای خودکار در این نشست ممکن نبود، چون checkout اجرایی و PHP/MySQL متصل در دسترس نبودند.
> هیچ موردی در جدول نتایج به‌عنوان PASS ثبت نشده مگر اجرای واقعی با شواهد.

## 1. لایه‌های تست

| لایه | ابزار پیشنهادی | دامنه |
|---|---|---|
| Static | `php -l`, PHPStan در صورت سازگاری | syntax و خطاهای ایستا |
| Unit | PHPUnit یا harness سبک سازگار با PHP فعلی | Auth policy، entitlement، محاسبات و state machine |
| Integration | PHPUnit + MySQL/MariaDB disposable | query، transaction، migration، tenant isolation |
| API contract | تست HTTP با سرور محلی | status، schema، validation، CSRF و rate limit |
| Browser/E2E | Playwright | login، navigation، CRUD، سفارش و نقش‌ها |
| Security regression | تست‌های منفی اختصاصی | IDOR، CSRF، XSS، upload، open redirect و privilege escalation |

انتخاب ابزار نهایی باید با نسخه PHP موجود در محیط واقعی و نبود/وجود Composer تطبیق داده شود. نصب dependency یا تغییر toolchain در این مرحله انجام نشده است.

## 2. محیط تست

- دیتابیس اختصاصی disposable با نامی مانند `digital_menu_test`.
- هرگز از DB production یا داده واقعی بدون masking استفاده نشود.
- fixtureهای حداقلی: Tenant A و B، owner A و B، staff A، super_admin، چند محصول/دسته/سفارش متعلق به هر Tenant.
- اجرای هر suite با setup/teardown قابل تکرار.
- secret و APP_KEY آزمایشی مستقل.
- اجرای migration از baseline قدیمی و بررسی upgrade.
- هر تست destructive فقط روی DB تستی که نام آن صریحاً allowlist شده است.

## 3. تست‌های P0 — قبل از SaaS Core

### Tenant isolation

| ID | سناریو | انتظار |
|---|---|---|
| TEN-001 | owner A درخواست سفارش متعلق به B | 404/403 طبق قرارداد؛ بدون افشای داده |
| TEN-002 | owner A محصول متعلق به B را ویرایش/حذف کند | رد |
| TEN-003 | owner A شناسه دسته B را هنگام ساخت محصول ارسال کند | رد |
| TEN-004 | owner A میز B را برای سفارش انتخاب کند | رد |
| TEN-005 | owner A فایل خصوصی B را دریافت/حذف کند | رد |
| TEN-006 | owner A customer/order/reward/campaign B را بخواند | رد |
| TEN-007 | super_admin بدون acting tenant وارد عملیات tenant-scoped شود | انتخاب context الزامی |
| TEN-008 | super_admin با acting tenant A رکورد B را دستکاری کند | رد |
| TEN-009 | child rows سفارش از Tenant دیگر به order page راه پیدا کنند | رد |

### Authentication و authorization

| ID | سناریو | انتظار |
|---|---|---|
| AUTH-001 | ورود موفق | session ID rotate و CSRF rotate |
| AUTH-002 | کاربر disabled | رد |
| AUTH-003 | Tenant suspended | رد |
| AUTH-004 | ۵ شکست شناسه در پنجره lockout | قفل مطابق policy |
| AUTH-005 | staff به مدیریت کاربران/تنظیمات دسترسی پیدا کند | 403 |
| AUTH-006 | owner به Tenant platform routes دسترسی پیدا کند | 403 |
| AUTH-007 | logout با GET یا POST بدون CSRF | رد |
| AUTH-008 | تغییر password اجباری | فقط مسیرهای مجاز تا تکمیل تغییر |

### API و ورودی

| ID | سناریو | انتظار |
|---|---|---|
| API-001 | ورودی ناقص سفارش | 422 و عدم ثبت |
| API-002 | قیمت جعلی از کلاینت | محاسبه از DB |
| API-003 | menu/table/product cross-tenant | رد |
| API-004 | cookie-auth mutation بدون CSRF | 419 |
| API-005 | عبور از rate limit | 429 و Retry-After |
| API-006 | payload ناشناخته/بزرگ | رد کنترل‌شده |
| API-007 | خطای داخلی | بدون SQL/stack trace |

## 4. تست‌های Regression محصول فعلی

- ثبت سفارش با QR و با slug.
- اعتبارسنجی تمام محصولات و availability از دیتابیس.
- محاسبه subtotal از قیمت سرور.
- transitionهای مجاز/غیرمجاز سفارش.
- تکمیل سفارش و ثبت امتیاز وفاداری حداکثر یک بار.
- redemption هم‌زمان و جلوگیری از خرج دوباره امتیاز.
- موجودی جایزه در رقابت هم‌زمان منفی نشود.
- آپلود فقط تصویر واقعی مجاز، محدودیت حجم و ابعاد.
- URL امضاشده رسانه و رد امضای دستکاری‌شده/منقضی.
- ثبت/حذف کمپین و پاکسازی فایل فقط در مالکیت Tenant.
- صفحه‌بندی و فیلترها با سقف server-side.

## 5. تست‌های معماری مقصد

این موارد تا ساخته‌شدن Core جدید قابل اجرا نیستند؛ ابتدا به‌عنوان contract test تعریف می‌شوند:

- Membership چند Tenant و لغو عضویت.
- انتخاب Tenant context و انقضای context.
- Branch scope در read/write/export.
- Industry Registry و وضعیت development/testing/published/disabled.
- Product/Module compatibility و جلوگیری از dependency cycle.
- Plan/Entitlement و snapshot/version هنگام خرید.
- entitlement limit و race condition در مصرف سهمیه.
- Dashboard navigation از registry؛ عدم اجرای component ثبت‌نشده.
- API permission + entitlement مستقل از visibility UI.

## 6. Playwright flows

1. guest → login → dashboard.
2. تغییر رمز اجباری → دسترسی به داشبورد.
3. navigation بر اساس role.
4. owner: ایجاد و ویرایش محصول و دسته.
5. owner: مشاهده سفارش و transition وضعیت.
6. staff: عملیات سفارش مجاز و رد عملیات مدیریت کاربران.
7. owner A: URL مستقیم رکورد B.
8. public menu → cart → order submit.
9. آپلود فایل و نمایش رسانه.
10. logout و عدم دسترسی به صفحات خصوصی با back/refresh.

## 7. معیار گزارش نتیجه

هر اجرای تست باید این داده‌ها را ثبت کند:
- commit SHA و نسخه برنامه.
- نسخه PHP، DB و browser.
- نام suite و تعداد PASS/FAIL/SKIP.
- log خطا و screenshot/trace برای E2E شکست‌خورده.
- DB fixture version.
- مدت اجرا.
- محدودیت‌ها و flaky tests.

## 8. وضعیت واقعی این نوبت

| بررسی | نتیجه |
|---|---|
| خواندن و دسته‌بندی سناریوها | انجام شد |
| ایجاد test plan | انجام شد |
| اجرای `php -l` روی تمام فایل‌ها | اجرا نشد |
| اجرای PHPUnit | اجرا نشد |
| اجرای integration با MariaDB | اجرا نشد |
| اجرای Playwright | اجرا نشد |
| تست امنیتی زنده | اجرا نشد |

**گیت خروج:** هیچ ادعای PASS تا زمان اجرای واقعی ثبت نمی‌شود. قبل از شروع فاز یک، حداقل TEN-001 تا TEN-009، AUTH-001 تا AUTH-008 و API-001 تا API-007 باید در محیط ایزوله اجرا شوند.
