# تصمیم‌های معماری فاز صفر منوچی — پیش‌نویس قابل بازبینی

> وضعیت: پیشنهاد فنی بر پایه ممیزی اولیه؛ تصمیم‌های دامنه‌ای و اجرایی نهایی پس از تکمیل بررسی call-siteها و اجرای تست‌ها ثبت می‌شوند.
> شاخه: `phase-0/audit`

## ADR-001 — حفظ پشته فعلی و Modular Monolith

**وضعیت پیشنهادی:** پذیرش

- PHP 8.1+، MVC اختصاصی، PDO و MySQL/MariaDB فعلاً حفظ شوند.
- مرزهای ماژول در لایه‌های کد، قراردادها، مالکیت داده و تست مشخص شوند.
- Microservices، تغییر فریم‌ورک یا بازنویسی Frontend تا وقتی نیاز عملیاتی/تیمی اثبات نشده، انجام نشود.

**دلیل:** مخزن Core و قابلیت‌های کاربردی دارد؛ بازنویسی پیش از اثبات محدودیت، هزینه و ریسک مهاجرت را بی‌دلیل بالا می‌برد.

## ADR-002 — جداسازی User از Tenant Membership

**وضعیت پیشنهادی:** پذیرش؛ نیازمند ERD و migration plan

مدل مفهومی پیشنهادی:

- `users`: هویت و اطلاعات ورود شخص.
- `tenants`: کسب‌وکار/مشتری سازمانی منوچی.
- `tenant_memberships`: اتصال کاربر به Tenant، وضعیت عضویت و نقش پایه.
- `membership_permissions` یا ساختار policy مناسب: مجوزهای اختصاصی عضویت، در صورت نیاز واقعی.
- `branches`: واحد/شعبه متعلق به Tenant.
- `membership_branch_scopes`: محدوده شعبی که عضویت اجازه دسترسی دارد، در صورت نیاز.

قیود:
- شناسه Tenant از ورودی خام درخواست به‌تنهایی معتبر نیست.
- کاربر می‌تواند عضو چند Tenant باشد.
- هر query متعلق به Tenant باید context سمت سرور را اعمال کند.
- حذف/تعلیق عضویت نباید باعث حذف هویت شخص شود.
- super admin باید مسیر act-as مشخص، قابل audit و قابل خروج داشته باشد.

## ADR-003 — Industry Registry و Product Catalog

**وضعیت پیشنهادی:** پذیرش

مدل مفهومی:
- `industries`: کاتالوگ صنف‌ها با slug پایدار و وضعیت انتشار.
- `products`: محصولات SaaS قابل عرضه؛ ممکن است یک Industry یک محصول یا چند بسته محصول داشته باشد.
- `industry_modules` / `product_modules`: ماژول‌های الزامی/اختیاری و نسخه سازگار.
- `tenant_industries` یا فیلد/رابطه domain-approved: صنف Tenant؛ چندصنفی بودن فقط در صورت نیاز واقعی پشتیبانی شود.

`tenants.category` به ENUM محدود نباید به‌عنوان Registry نهایی باقی بماند. مهاجرت باید با mapping داده‌های فعلی مثل cafe، restaurant و bakery انجام شود.

وضعیت عرضه محصول از اشتراک Tenant مستقل است؛ نمونه وضعیت محصول: `development`, `testing`, `published`, `disabled`.

## ADR-004 — Plan و Entitlement Engine

**وضعیت پیشنهادی:** پذیرش؛ جزئیات مدل پس از تطبیق پلن‌ها

مفاهیم جدا:
- Plan: بسته تجاری برای یک محصول/صنف و دوره قیمت‌گذاری.
- Feature: قابلیت دارای شناسه پایدار.
- Entitlement: حق استفاده‌ای که Plan یا Add-on اعطا می‌کند.
- Limit: سقف عددی/مصرفی مثل تعداد شعب، کاربران یا حجم فایل.
- Subscription: قرارداد فعال/غیرفعال Tenant برای محصول و پلن.
- Subscription Item/History: در صورت نیاز به چند محصول یا سابقه تغییر.

قواعد:
- نام قابلیت‌ها شناسه پایدار و مستقل از متن UI داشته باشند.
- مقدار entitlement باید قابل versioning و تست باشد.
- کنترل نهایی در Backend انجام شود؛ پنهان‌کردن UI صرفاً UX است.
- Role/Permission و Entitlement یکی نیستند؛ هر دو برای تصمیم دسترسی لازم‌اند.
- تغییر قیمت یا متن پلن نباید حق اشتراک موجود را بی‌ردپا عوض کند.
- سه سطح پلن برای هر ۲۱ صنف، ۶۳ نرم‌افزار مستقل تولید نمی‌کند.

## ADR-005 — Authorization Policy و Tenant Context

**وضعیت پیشنهادی:** پذیرش

تصمیم دسترسی به یک منبع/عملیات باید حداقل این عوامل را بسنجد:
1. هویت و وضعیت نشست.
2. عضویت معتبر در Tenant انتخاب‌شده.
3. نقش/مجوز عملیاتی.
4. وضعیت محصول و Subscription.
5. Entitlement و سقف مصرف.
6. scope منبع: Tenant و در صورت لزوم Branch.

Context باید در ابتدای درخواست/Job resolve شود و به سرویس‌ها منتقل شود. Controller یا View نباید به‌تنهایی مرجع امنیتی باشد. مسیرهای API، فایل، export و jobها نیز مشمول همین سیاست‌اند.

## ADR-006 — Dashboard Engine

**وضعیت پیشنهادی:** پذیرش با محدودیت

Dashboard Engine باید Shell، Layout، Navigation، Theme tokens، Page/Widget registry و stateهای مشترک را ارائه کند.

- پیکربندی‌ها schema-versioned و validate شوند.
- پیکربندی فقط metadata و شناسه componentهای ثبت‌شده را معرفی کند.
- اجرای کد، SQL، template یا URL دلخواه از طریق config ممنوع باشد.
- صفحه تخصصی می‌تواند کامپوننت/صفحه واقعی ماژول را عرضه کند؛ همه چیز نباید JSON شود.
- نمایش منو بر اساس permission و entitlement برای UX است؛ API و route در Backend دوباره مجوز را بررسی می‌کنند.

## ADR-007 — قرارداد API

**وضعیت پیشنهادی:** طراحی در فاز صفر، اجرا تدریجی در فازهای بعد

- API عمومی فعلی باید تا زمان تعریف نسخه جدید backward-compatible بماند.
- مسیرهای جدید پلتفرم با prefix نسخه‌دار مانند `/api/v1` تعریف شوند.
- قالب پاسخ موفق و خطا، status code، validation errors، pagination و request correlation مستند شود.
- Auth برای APIهای مدیریتی از session امن یا token استاندارد با lifecycle روشن استفاده کند؛ شناسه/شماره تلفن یا secret در URL قرار نگیرد.
- هر endpoint باید auth، CSRF در صورت cookie-auth، tenant scope، permission و entitlement را مشخص کند.
- endpointهای عمومی منو/ثبت سفارش از API مدیریتی Tenant جدا و policy مستقل داشته باشند.

## ADR-008 — دیتابیس و مهاجرت

**وضعیت پیشنهادی:** پذیرش

- `database.sql` طبق `AGENTS.md` مرجع کامل Schema و seed canonical باقی بماند.
- فایل فعلی destructive است و روی دیتابیس حاوی داده واقعی اجرا نشود.
- تغییرات محیط موجود فقط از طریق migration شماره‌دار، غیرمخرب، بازبینی‌شده و دارای روش rollback/forward-fix اعمال شوند.
- هر migration باید با تغییر متناظر در `database.sql` هماهنگ باشد.
- پیش از migration: backup، بررسی حجم/قفل، سازگاری نسخه برنامه و برنامه بازگشت.
- داده‌های فعلی باید با mapping مستند به Industry/Plan/Membership جدید منتقل شوند؛ حذف داده به‌عنوان shortcut ممنوع.

## ADR-009 — محیط‌ها و Secrets

**وضعیت پیشنهادی:** پذیرش

- Development، Test، Staging و Production از نظر DB، APP_KEY، credentials و storage جدا باشند.
- فایل `.env` هرگز commit نشود؛ فقط `.env.example` بدون secret واقعی نسخه‌بندی شود.
- Test فقط از دیتابیس disposable و داده مصنوعی استفاده کند.
- Production secrets و backup در خارج از repository و خارج از docroot نگهداری شوند.
- هیچ تست destructive روی محیطی که مالکیت و داده آن مشخص نیست اجرا نشود.

## ADR-010 — تست و کیفیت

**وضعیت پیشنهادی:** پذیرش

- Unit برای منطق مستقل (policy، entitlement، محاسبات).
- Integration برای DB، tenant isolation، auth و API.
- Browser/E2E برای جریان‌های حیاتی پنل و مشتری.
- Security regression برای IDOR، CSRF، SQLi، XSS، upload و rate limit.
- تست‌های منفی tenant isolation و entitlement باید اجباری باشند.
- هر قابلیت جدید همراه تست و مستندات قابل بازتولید merge شود.

## ADR-011 — دامنه URL و مسیریابی محصولات

**وضعیت:** عمداً باز / تصمیم‌گیری موکول شده

فعلاً الگوی URL نهایی، path-based یا subdomain-based، انتخاب نمی‌شود. در Development می‌توان مسیرهای آزمایشی را بعداً با توجه به معماری نهایی ایجاد کرد؛ در این مرحله تصمیم مهم‌تر، تفکیک Product/Tenant/Subscription و اعمال policy سمت Backend است.

## تصمیم‌هایی که هنوز به داده بیشتر نیاز دارند

- آیا Tenant فقط یک Industry دارد یا چند محصول صنفی می‌تواند فعال کند؟
- کاربر چند Tenant و چند Branch را می‌تواند هم‌زمان انتخاب کند؟
- نقش‌ها global، tenant-specific یا membership-specific باشند؟
- مدل مشتری/مراجع/هنرجو/مهمان چقدر مشترک است؟
- آیا Branch در تمام صنف‌ها لازم است یا مفهوم Organization Unit عمومی‌تر مناسب‌تر است؟
- entitlementهای quota چگونه مصرف و reset شوند؟
- پلن‌های فروخته‌شده هنگام تغییر catalog چه snapshotی نگه دارند؟
- روش migration و rollback پس از مشاهده schema و داده واقعی چگونه باشد؟
