# قرارداد API گردش‌کار ۱۷ صنف باقی‌مانده — فاز چهار

## محدوده و امنیت

این قرارداد برای Productهایی است که Industry آن‌ها یکی از ۱۷ صنف زیر است. Product ID از مسیر مشخص می‌شود و TenantContext باید همان Product و Branch را مجاز بداند.

- احراز هویت برای همه مسیرها الزامی است.
- عملیات POST علاوه بر Auth به CSRF معتبر نیاز دارد.
- دسترسی با ModuleAccess، entitlement مربوط به `{industry}.operations.enabled` و permissionهای `industry.{industry}.view/manage` کنترل می‌شود.
- همه Queryها با `tenant_id + product_id + branch_id` محدود می‌شوند.
- `code` در هر Branch برای همان Tenant/Product یکتا است.
- جدول و نام ستون از ورودی API انتخاب نمی‌شوند؛ mapping در کد ثابت است.
- `limit` در GET بین ۱ تا ۱۰۰ محدود می‌شود؛ فیلتر `status` اختیاری است.
- در POST ایجاد، status اولیه از تعریف همان جدول می‌آید؛ status ورودی کاربر نادیده گرفته می‌شود.
- API در این برش Create/List/Transition دارد؛ Update/Delete عمومی ارائه نشده است.

## Endpointها

| Method | Path | شرح |
|---|---|---|
| GET | `/tenant/products/{productId}/industry-workflow?branch_id=0&limit=50&status=...` | فهرست رکوردهای صنف |
| POST | `/tenant/products/{productId}/industry-workflow` | ایجاد رکورد |
| POST | `/tenant/products/{productId}/industry-workflow/{recordId}/transition` | تغییر وضعیت با بدنه `{ "status": "..." }` |

در POST ایجاد، `branch_id` باید در بدنه قرار گیرد. مقدار پیش‌فرض Branch برابر صفر است.

## قرارداد داده و State Machine

در همه موارد `code` الزامی است. فیلدهای داخل بخش «الزامی» علاوه بر code باید ارسال شوند؛ سایر فیلدها اختیاری‌اند.

| Industry | جدول | فیلدهای الزامی | فیلدهای اختیاری | وضعیت‌ها به ترتیب |
|---|---|---|---|---|
| gym | gym_memberships | member_name, plan_name, starts_at, ends_at | phone, session_limit, sessions_used | active → suspended / expired / canceled؛ suspended → active / canceled |
| apparel | apparel_variants | product_name, sku | size_label, color_label, stock_qty, unit_price | active → inactive / discontinued؛ inactive → active / discontinued |
| real-estate | real_estate_listings | title, property_type, city | district, area_sqm, bedrooms, asking_price | draft → active / archived؛ active → reserved / sold / rented / archived؛ reserved → active / sold / rented |
| travel-agency | travel_bookings | trip_name, lead_name, departure_at, capacity | contact_phone, passenger_count, total_price | pending → confirmed / canceled؛ confirmed → paid / canceled؛ paid → completed |
| hotel | hotel_reservations | room_code, guest_name, starts_at, ends_at | guest_count, total_price | pending → confirmed / canceled؛ confirmed → checked_in / canceled / no_show؛ checked_in → checked_out |
| auto-repair | auto_repair_work_orders | vehicle_plate, customer_name, problem_summary | contact_phone, estimated_cost, approved_cost | received → inspecting / canceled؛ inspecting → awaiting_approval / approved / canceled؛ awaiting_approval → approved / canceled؛ approved → in_progress / canceled؛ in_progress → ready / canceled؛ ready → delivered |
| car-wash | car_wash_queue | vehicle_plate, service_name | customer_name, package_name, queued_at, price | queued → washing / canceled؛ washing → quality_check / canceled؛ quality_check → washing / ready؛ ready → completed |
| pet-shop | petshop_catalog_items | sku, item_name, category | species, stock_qty, unit_price | active → inactive / discontinued؛ inactive → active / discontinued |
| clinic | clinic_appointments | provider_name, starts_at | duration_minutes, visit_type | scheduled → confirmed / canceled؛ confirmed → checked_in / canceled / no_show؛ checked_in → completed |
| veterinary | veterinary_appointments | provider_name, starts_at | duration_minutes, appointment_kind | scheduled → confirmed / canceled؛ confirmed → checked_in / canceled / no_show؛ checked_in → completed |
| bakery | bakery_custom_orders | customer_name, product_name, delivery_at | contact_phone, quantity, price, design_notes | pending → confirmed / canceled؛ confirmed → in_production / canceled؛ in_production → ready / canceled؛ ready → delivered |
| florist | florist_orders | customer_name, occasion, delivery_at | contact_phone, message, price | pending → confirmed / canceled؛ confirmed → preparing / canceled؛ preparing → ready / canceled؛ ready → out_for_delivery / delivered؛ out_for_delivery → delivered |
| laundry | laundry_orders | customer_name, item_count, service_type, due_at | contact_phone, total_price | received → sorting / canceled؛ sorting → washing / canceled؛ washing → drying / canceled؛ drying → ironing / ready؛ ironing → ready؛ ready → delivered |
| cleaning | cleaning_requests | customer_name, service_address, service_type, scheduled_at | contact_phone, assigned_staff | requested → scheduled / canceled؛ scheduled → assigned / canceled؛ assigned → in_progress / canceled؛ in_progress → completed / canceled |
| photography | photography_projects | customer_name, package_name, session_at | contact_phone, delivery_due_at, price | inquiry → booked / archived؛ booked → shooting / archived؛ shooting → editing؛ editing → review؛ review → editing / delivered؛ delivered → archived |
| event-venue | event_bookings | customer_name, event_type, space_name, event_at, guest_count | contact_phone, quoted_price | inquiry → quoted / canceled؛ quoted → reserved / canceled؛ reserved → confirmed / canceled؛ confirmed → completed / canceled |
| service-company | service_work_orders | customer_name, service_type, service_location | contact_phone, scheduled_at, assigned_technician, sla_due_at | requested → scheduled / canceled؛ scheduled → assigned / canceled؛ assigned → in_progress / canceled؛ in_progress → blocked / completed؛ blocked → in_progress / canceled |

## اعتبارسنجی دامنه

- کد رکورد ۲ تا ۶۰ نویسه و شامل حروف/عدد/نقطه/خط تیره/زیرخط است.
- فیلدهای عددی منفی پذیرفته نمی‌شوند.
- تاریخ و زمان باید دقیقاً به شکل `YYYY-MM-DD` یا `YYYY-MM-DD HH:MM:SS` باشند.
- عضویت باشگاه: پایان بعد از شروع؛ مصرف جلسه از سقف بیشتر نمی‌شود.
- رزرو سفر: تعداد مسافر مثبت و از ظرفیت ثبت‌شده همان رزرو بیشتر نیست.
- رزرو هتل: پایان اقامت بعد از شروع و تعداد مهمان مثبت است.
- قنادی: تعداد سفارش مثبت است.
- خشکشویی: تعداد اقلام حداقل یک است.
- تالار: تعداد مهمان مثبت است.
- کلینیک/دامپزشکی: مدت نوبت ۵ تا ۴۸۰ دقیقه است.
- آتلیه: زمان تحویل زودتر از زمان عکاسی نیست.
- شرکت خدماتی: SLA در صورت ثبت، قبل از زمان برنامه‌ریزی‌شده قرار نمی‌گیرد.
- انتقال وضعیت فقط مطابق State Machine مجاز است و در تراکنش با قفل رکورد انجام می‌شود.

## خطاها

- 401: کاربر احراز هویت نشده است.
- 403: Tenant/Product/Branch، عضویت، ماژول، permission یا entitlement مجاز نیست.
- 409: کد تکراری یا نقض محدودیت پایگاه داده.
- 422: ورودی نامعتبر یا فیلد الزامی/قالب داده نادرست.
- 404/Domain error: رکورد در Scope جاری پیدا نمی‌شود یا انتقال وضعیت مجاز نیست؛ لایه API در حال حاضر خطاهای Domain را با 403 برمی‌گرداند.

## مرز داده حساس

جدول‌های clinic و veterinary فقط زمان‌بندی اداری ارائه‌دهنده را ذخیره می‌کنند. شناسه یا نام بیمار/حیوان، شرح مراجعه، تشخیص، نسخه، پرونده درمانی، تصویر و فایل بالینی در این مدل وجود ندارد. اضافه‌کردن چنین داده‌هایی نیازمند سیاست مصوب حریم خصوصی، retention، دسترسی اضطراری، audit و حذف است.

## محدودیت‌های شناخته‌شده

این قرارداد یک برش عملیاتی اولیه است، نه کل دامنه تجاری محصول. کنترل هم‌پوشانی اتاق/ارائه‌دهنده/فضای رویداد، ظرفیت تجمیعی سفر بین چند رزرو، مصرف واقعی موجودی از طریق Inventory Ledger، پرداخت/تسویه، شیفت‌بندی، فایل امن، گزارش‌گیری تخصصی، pagination مبتنی بر cursor و Update/Delete باید قبل از پذیرش تجاری هر محصول طراحی و تست شوند.
