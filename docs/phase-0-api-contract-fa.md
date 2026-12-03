# قرارداد API منوچی — فاز صفر

> وضعیت: قرارداد هدف برای APIهای جدید؛ جایگزین یا تغییر دهنده API فعلی نیست.
> API فعلی در `api/index.php` مسیرهای بدون نسخه دارد و باید تا زمان مهاجرت سازگار بماند.

## 1. وضع موجود

API فعلی با Router اختصاصی و PATH_INFO در `api/index.php` ارائه می‌شود. مسیرهای مشاهده‌شده:

| Method | Path | سطح دسترسی | توضیح |
|---|---|---|---|
| GET | `/` | عمومی | نام سرویس و نسخه ۱ |
| GET | `/health` | عمومی | وضعیت DB |
| POST | `/auth/login` | عمومی + rate limit | ورود با identifier/password |
| POST | `/auth/logout` | session + CSRF | خروج |
| GET | `/auth/me` | session | اطلاعات کاربر جاری |
| GET | `/menu/{slug}` | عمومی | منوی منتشرشده کسب‌وکار |
| GET | `/menu/qr/{token}` | عمومی | منو از QR |
| POST | `/orders` | عمومی + rate limit | ثبت سفارش |
| GET | `/ads` | عمومی + rate limit | دریافت کمپین |
| POST | `/ads/{id}/{event}` | عمومی + rate limit | ثبت impression/click |
| POST | `/contact` | عمومی + rate limit | ثبت پیام تماس |

API مدیریتی Tenant در این فایل مشاهده نشد. پنل فعلی در `admin/index.php` مسیرهای خودش را دارد.

## 2. اصول قرارداد نسخه بعد

- مسیرهای جدید پلتفرم زیر `/api/v1` تعریف شوند؛ API فعلی حذف یا ناگهان جابه‌جا نشود.
- مسیر عمومی مشتری و مسیر مدیریتی کسب‌وکار در namespace و policy از هم جدا باشند.
- تمام پاسخ‌ها JSON با UTF-8 و `Cache-Control: no-store` باشند.
- تمام ورودی‌ها server-side validate شوند؛ قیمت، نقش، tenant_id، plan_id، entitlement و وضعیت سفارش از کلاینت trusted نیست.
- API هیچ‌وقت شناسه Tenant را از body/query به‌عنوان مجوز قبول نکند.
- برای هر route، auth mode، CSRF policy، permission، entitlement، tenant scope و rate limit باید مستند باشد.
- هیچ secret، token یا شناسه حساس در URL قرار نگیرد.
- قرارداد API باید مستقل از UI باشد و UI فقط مصرف‌کننده آن باشد.

## 3. گروه‌بندی مسیرهای هدف

این‌ها الگوهای طراحی‌اند، نه endpointهای پیاده‌سازی‌شده.

### Identity

| Method | Pattern | هدف |
|---|---|---|
| POST | `/api/v1/auth/login` | ورود |
| POST | `/api/v1/auth/logout` | خروج |
| GET | `/api/v1/auth/me` | هویت و عضویت‌های قابل انتخاب |
| GET | `/api/v1/auth/tenants` | فهرست Tenantهای عضو |
| POST | `/api/v1/auth/tenant-context` | انتخاب Tenant context مجاز |

### Platform catalog

| Method | Pattern | هدف |
|---|---|---|
| GET | `/api/v1/catalog/industries` | فهرست صنف‌های منتشرشده |
| GET | `/api/v1/catalog/products` | محصولات قابل عرضه |
| GET | `/api/v1/catalog/products/{slug}` | جزئیات محصول و ماژول‌ها |
| GET | `/api/v1/catalog/plans?product={slug}` | پلن‌های محصول |

### Tenant administration

| Method | Pattern | هدف |
|---|---|---|
| GET/POST | `/api/v1/tenants` | فهرست/ایجاد Tenant طبق policy |
| GET/PATCH | `/api/v1/tenants/{tenantId}` | مشاهده/ویرایش |
| GET/POST | `/api/v1/tenants/{tenantId}/members` | عضویت‌ها |
| GET/POST | `/api/v1/tenants/{tenantId}/branches` | شعب |
| GET | `/api/v1/tenants/{tenantId}/subscriptions` | وضعیت اشتراک و entitlement |

### Industry module APIs

ماژول هر صنف namespace خودش را دارد؛ نمونه مفهومی:

- `/api/v1/restaurant/...`
- `/api/v1/education/...`
- `/api/v1/appointments/...`

وجود route به‌تنهایی مجوز دسترسی نیست. registry فقط handlerهای ثبت‌شده و نسخه‌سازگار را expose می‌کند.

## 4. قالب پاسخ

### موفق

```json
{
  "data": {},
  "meta": {
    "request_id": "server-generated-id"
  }
}
```

### خطا

```json
{
  "error": {
    "code": "validation_failed",
    "message": "ورودی معتبر نیست.",
    "fields": {
      "name": ["این فیلد الزامی است."]
    }
  },
  "meta": {
    "request_id": "server-generated-id"
  }
}
```

قالب فوق هدف برای API جدید است؛ پاسخ‌های API فعلی تا زمان نسخه‌بندی بدون تغییر باقی می‌مانند.

## 5. کدهای HTTP

| Status | کاربرد |
|---:|---|
| 200 | موفق |
| 201 | ایجاد موفق |
| 204 | موفق بدون body |
| 400 | درخواست بدساخت |
| 401 | احراز هویت لازم است |
| 403 | هویت معتبر است ولی مجوز ندارد |
| 404 | منبع/مسیر در scope قابل مشاهده نیست |
| 409 | تعارض وضعیت/نسخه |
| 422 | اعتبارسنجی معنایی ناموفق |
| 429 | rate limit |
| 500 | خطای غیرمنتظره؛ بدون افشای جزئیات داخلی |

## 6. قواعد امنیت و scope

1. برای session-cookie auth، تمام درخواست‌های تغییردهنده state باید CSRF داشته باشند.
2. اگر در آینده Bearer token اضافه شد، lifecycle، expiry، rotation، revocation و storage آن باید جداگانه طراحی شود؛ token در query string ممنوع.
3. ابتدا هویت، سپس Membership و Tenant context از سمت سرور resolve شود.
4. مجوز عملیات با Permission/Role بررسی شود.
5. entitlement محصول و limit مصرف بررسی شود.
6. resource با tenant_id و branch scope محدود شود.
7. routeهای عمومی منو/سفارش عمداً policy عمومی محدود خود را دارند؛ این استثنا نباید به routeهای مدیریتی سرایت کند.
8. خطای 404 برای resource خارج از scope می‌تواند برای جلوگیری از افشای وجود رکورد استفاده شود؛ رفتار باید در کل API یکدست باشد.
9. pagination سقف server-side دارد؛ sort/filter فقط allowlist.
10. لاگ درخواست نباید password، session id، token یا داده حساس شخصی را ثبت کند.

## 7. قرارداد خطا و اعتبارسنجی

- خطای validation شامل نام فیلد و پیام قابل نمایش است؛ stack trace و SQL برنمی‌گردد.
- خطاهای business مانند transition نامعتبر، موجودی ناکافی و entitlement ناکافی کدهای پایدار دارند.
- خطاهای تکرارپذیر با request id قابل پیگیری‌اند.
- عملیات مالی/سفارش در صورت نیاز به retry باید idempotency key و unique constraint داشته باشد؛ پشتیبانی آن تا طراحی دقیق پرداخت/سفارش باز است.

## 8. معیار پذیرش API جدید

- OpenAPI یا مستند route machine-readable در کنار مستند انسانی نگهداری شود.
- تست contract برای status، schema، خطا و pagination وجود داشته باشد.
- تست منفی Tenant A/B برای هر resource مدیریتی وجود داشته باشد.
- تست نقش، entitlement، CSRF و rate limit وجود داشته باشد.
- API عمومی و مدیریتی از نظر auth و rate policy جدا باشند.
- هیچ endpoint جدیدی تا زمان عبور از تست‌های فوق production-ready اعلام نشود.
