# دفتر تصمیم‌های معماری فاز چهار (ADR Register)

> نسخه 1.0 — 2026-12-02  
> وضعیت تمام موارد زیر: **Proposed / Needs Product Approval** مگر آنکه خلاف آن ذکر شود.  
> این سند تصمیم قطعی محصول یا حقوقی ایجاد نمی‌کند.

## ADR-004-001 — داده‌های Clinic و Veterinary

**وضعیت:** Proposed — پیاده‌سازی داده درمانی Blocked  
**زمینه:** verticalهای فعلی Clinic/Veterinary صرفاً زمان‌بندی اداری ارائه‌دهنده را نگه می‌دارند. گسترش به هویت بیمار/حیوان، شرح مراجعه، تشخیص، نسخه، فایل یا سوابق درمانی ریسک حریم خصوصی و دسترسی بالایی دارد.

**پیشنهاد فنی موقت:**
- تا تصویب سیاست، فقط زمان نوبت، مدت، نوع اداری غیرحساس و provider scheduling ذخیره شود.
- پرونده بیمار/حیوان، تشخیص، شرح درمان، نسخه و فایل بالینی اضافه نشود.
- اگر در آینده تأیید شد، داده درمانی در مرز دامنه‌ای مستقل، با permissionهای جزئی، audit مقاوم در برابر دستکاری، دسترسی اضطراری کنترل‌شده و logging حداقلی طراحی شود.
- retention، حذف، export، رضایت و دسترسی اضطراری باید پیش از schema نهایی مصوب شوند.

**گزینه‌های باز:** حداقل داده اداری / پرونده کامل با policy مستقل / عدم ارائه این قابلیت در محصول.

**تصمیم موردنیاز مالک محصول:** دامنه داده مجاز، مسئولیت و policy نگهداری/حذف و مدل دسترسی اضطراری.

**پیامد تا تصمیم:** فقط scheduling اداری قابل توسعه است؛ هر فیلد بالینی Blocked می‌ماند.

## ADR-004-002 — مرز Financial، Payment و Settlement

**وضعیت:** Proposed — ledger و سیاست مالی نهایی Blocked  
**زمینه:** قیمت و وضعیت‌هایی مانند `paid` در vertical workflowها برای ثبت مالی معتبر کافی نیستند. درگاه پرداخت و جریان فروش پلتفرم متعلق به فاز پنج است.

**پیشنهاد فنی موقت:**
- قیمت snapshot، invoice، payment attempt، payment confirmation، refund، commission و settlement موجودیت‌های جدا باشند.
- تغییرات مالی به‌صورت رویداد append-only و با source reference ثبت شوند.
- تمام commandهای مالی idempotent باشند.
- هیچ workflow status به تنهایی اثبات پرداخت نباشد.
- فاز چهار می‌تواند قرارداد domain و payment method abstraction را طراحی کند، اما درگاه/Provisioning فاز پنج باقی می‌ماند.

**گزینه‌های باز:** ارز/واحد، precision و rounding، مالیات، تخفیف، سیاست پیش‌پرداخت/لغو، زمان شناسایی commission، refund جزئی و reconciliation.

**تصمیم موردنیاز مالک محصول/متخصص مالی:** سیاست‌های تجاری و حسابداری لازم برای محصولات هدف.

**پیامد تا تصمیم:** schema عمومی قابل توسعه باشد، اما قواعد مالی/قانونی قطعی یا محاسبات نهایی ادعا نشوند.

## ADR-004-003 — Customer Identity و Deduplication

**وضعیت:** Proposed — policy deduplication Blocked  
**زمینه:** ۱۷ workflow نام/تلفن را مستقیم ذخیره می‌کنند؛ مدل legacy Customer نیز Product/Branch scope مشترک را اثبات نمی‌کند. ادغام بی‌قاعده مشتریان بین محصولات می‌تواند اطلاعات و دسترسی را ناخواسته ترکیب کند.

**پیشنهاد فنی موقت:**
- Customer profile از هر transaction/booking/workflow جدا باشد.
- مرز اولیه هویت در Tenant تعریف شود؛ رابطه Product/Branch با customer از طریق reference و policy مجاز باشد.
- هیچ merge خودکار صرفاً بر اساس نام یا تلفن انجام نشود.
- contact visibility و consent جداگانه کنترل شوند.
- دامنه‌های حساس (درمانی/هویتی) بدون policy مستقل با Customer عمومی ادغام نشوند.

**گزینه‌های باز:** Customer per Tenant، Customer per Product، یا Tenant identity با Product-specific profiles.

**تصمیم موردنیاز مالک محصول:** رفتار مشتری مشترک بین دو SaaS یک Tenant و سیاست تشخیص/ادغام رکورد تکراری.

**پیامد تا تصمیم:** service contract و isolation طراحی می‌شود؛ auto-merge و cross-product sharing فعال نمی‌شود.

## ADR-004-004 — Document Ownership، Access و Retention

**وضعیت:** Proposed — نگهداری داده حساس Blocked  
**زمینه:** فایل‌های قرارداد، مدارک سفر، تصاویر مشتری و اسناد املاک نیاز به دسترسی خصوصی و دوره نگهداری دارند. URL مستقیم نباید مجوز محسوب شود.

**پیشنهاد فنی موقت:**
- هر فایل به Tenant/Product/Branch و یک domain owner مشخص متصل شود.
- دسترسی در هر read/download مجدداً authorize شود.
- نام storage object تصادفی/opaque باشد؛ مسیر فیزیکی در API افشا نشود.
- لینک download کوتاه‌عمر، قابل انقضا و در صورت نیاز قابل لغو باشد.
- upload با allow-list نوع/اندازه و بررسی محتوای واقعی محافظت شود.
- audit فقط metadata لازم را ثبت کند؛ محتوای فایل در log قرار نگیرد.

**تصمیم موردنیاز مالک محصول:** دسته اسناد مجاز، retention، export، حذف، دسترسی مشتری/کارمند و اسناد قانونی.

**پیامد تا تصمیم:** فایل‌های عمومی/غیرحساس موجود می‌توانند طبق قرارداد فعلی استفاده شوند؛ ذخیره مدارک هویتی/درمانی و retention جدید Blocked است.

## ADR-004-005 — Timezone و بازه زمانی

**وضعیت:** Partially Accepted — timezone داشبورد تثبیت شد؛ timezone مستقل Tenant/Branch و مهاجرت داده همچنان Blocked  
**زمینه:** رزرو، کلاس، اقامت و اعزام به زمان محلی کسب‌وکار وابسته‌اند. DATETIME بدون timezone برای تبدیل و تغییر منطقه زمانی مبهم است.

**پیشنهاد فنی موقت:**
- هر Tenant/Branch باید timezone IANA مشخص داشته باشد.
- زمان ورودی API باید با offset یا timezone شناسه‌دار تفسیر شود.
- زمان مطلق در UTC ذخیره شود و زمان محلی فقط برای نمایش/قواعد کسب‌وکار محاسبه شود.
- بازه‌ها نیمه‌باز `[start, end)` باشند.
- timezone، DST، عبور از نیمه‌شب و مرز روز در تست‌ها پوشش داده شود.

**تصمیم موردنیاز مالک محصول:** timezone پیش‌فرض، timezone شعبه، نمایش و رفتار هنگام تغییر timezone.

**تصمیم ثبت‌شده در 2026-12-04 برای Dashboard Engine:**
- timezone تمام محاسبات تاریخ و بازه‌های داشبورد `Asia/Tehran` است.
- هر داشبورد فقط داده شعبه انتخاب‌شده را می‌خواند؛ تغییر شعبه باید Context جدید بسازد.
- قرارداد تاریخ Provider از بازه نیمه‌باز `[start,end)` استفاده می‌کند.
- timezone مستقل برای هر Tenant/Branch و تبدیل تاریخی DATETIMEها به UTC در این تصمیم تصویب نشده و نیازمند ADR و migration مستقل است.

**پیامد تا تصمیم:** کد فعلی DATETIMEهای بدون timezone را باید به‌عنوان محدودیت بشناسد؛ مهاجرت زمان‌ها بدون policy انجام نشود.

## ADR-004-006 — API Error، Idempotency و Concurrency

**وضعیت:** Proposed — قابل تثبیت فنی در مرحله 4.2/4.7  
**زمینه:** قرارداد فعلی vertical خطاهای domain را در بعضی موارد 403 گزارش می‌کند؛ همه commandها نیز idempotency key یا optimistic version عمومی ندارند.

**پیشنهاد:**
- 401 authentication، 403 authorization، 404 not found in current scope، 409 conflict/concurrency، 422 domain validation.
- commandهای دارای side effect از Idempotency-Key اتمیک استفاده کنند.
- قفل روی aggregate/resource مناسب باشد؛ tenant-wide lock موقت است.
- Updateهای حساس optimistic concurrency/version داشته باشند.

**تصمیم موردنیاز:** تأیید سیاست سازگاری API و backward compatibility؛ این تصمیم فنی است و می‌تواند در بازبینی کد فاز 4.2 نهایی شود.

## فهرست تصمیم‌های مسدودکننده

| شناسه | موضوع | چه چیزی متوقف می‌ماند |
|---|---|---|
| ADR-004-001 | داده درمانی | پرونده/تشخیص/نسخه/فایل بالینی |
| ADR-004-002 | قواعد مالی | tax/refund/settlement/commission نهایی |
| ADR-004-003 | هویت مشتری | merge و sharing خودکار بین Productها |
| ADR-004-004 | retention اسناد | مدارک هویتی/درمانی و policy حذف |
| ADR-004-005 | timezone | migration داده زمان و قرارداد نهایی |
| ADR-004-006 | API consistency | تثبیت backward compatibility و version policy |

## قاعده تغییر ADR

هر تصمیم Accepted باید شامل تصمیم‌گیرنده/تاریخ، گزینه انتخاب‌شده، گزینه‌های ردشده، پیامد فنی، migration/rollback و تست پذیرش باشد. تغییر schema یا رفتار قبل از ثبت تصمیم مجاز نیست اگر تصمیم، داده حساس یا نتیجه مالی/حقوقی را تحت تأثیر قرار دهد.
