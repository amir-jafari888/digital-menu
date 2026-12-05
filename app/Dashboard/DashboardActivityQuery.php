<?php
declare(strict_types=1);

namespace App\Dashboard;

use App\Core\Database;
use App\Core\TenantContext;

/**
 * Read-only, normalized activity query.
 * Legacy audit rows require generated product/branch scope columns; workflow
 * history and the domain outbox already carry explicit scope columns.
 */
final class DashboardActivityQuery
{
    /** @return array{state:string,rows:list<array<string,mixed>>,meta:array<string,mixed>,message:?string} */
    public function fetch(TenantContext $context, DashboardDataQuery $query): array
    {
        if ($context->tenantId < 1 || $context->productId < 1 || $context->branchId < 0) {
            throw new \DomainException('A valid tenant, product and branch context is required.');
        }

        $scope = [$context->tenantId, $context->productId, $context->branchId];
        $events = "SELECT CONCAT('audit:',ae.id) AS event_id,ae.event_key,ae.subject_type,ae.subject_id,ae.actor_user_id,ae.created_at,u.name AS actor_name
                   FROM audit_events ae LEFT JOIN users u ON u.id=ae.actor_user_id
                   WHERE ae.tenant_id=? AND ae.product_id=? AND ae.branch_id=?
                     AND NOT (
                       ae.event_key IN (
                         'salon.appointment.transition','salon.appointment.rescheduled',
                         'education.class.transition','industry.workflow.rescheduled',
                         'travel.departure.rescheduled','travel.departure.transition'
                       )
                       AND EXISTS (
                         SELECT 1 FROM workflow_event_history h
                         WHERE h.tenant_id=ae.tenant_id AND h.product_id=ae.product_id AND h.branch_id=ae.branch_id
                           AND h.subject_type=ae.subject_type AND h.subject_id=ae.subject_id
                           AND h.created_at BETWEEN DATE_SUB(ae.created_at,INTERVAL 2 SECOND) AND DATE_ADD(ae.created_at,INTERVAL 2 SECOND)
                       )
                     )
                   UNION ALL
                   SELECT CONCAT('workflow:',h.id) AS event_id,CONCAT('workflow.',h.action_key) AS event_key,h.subject_type,h.subject_id,h.actor_user_id,h.created_at,u.name AS actor_name
                   FROM workflow_event_history h LEFT JOIN users u ON u.id=h.actor_user_id
                   WHERE h.tenant_id=? AND h.product_id=? AND h.branch_id=?
                   UNION ALL
                   SELECT CONCAT('outbox:',d.id) AS event_id,d.event_key,d.aggregate_type AS subject_type,d.aggregate_id AS subject_id,
                          CAST(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(d.payload_json,'$.actor_user_id')),'') AS UNSIGNED) AS actor_user_id,
                          d.created_at,u.name AS actor_name
                   FROM domain_event_outbox d
                   LEFT JOIN users u ON u.id=CAST(NULLIF(JSON_UNQUOTE(JSON_EXTRACT(d.payload_json,'$.actor_user_id')),'') AS UNSIGNED)
                   WHERE d.tenant_id=? AND d.product_id=? AND d.branch_id=?
                     AND NOT (
                       d.event_key='workflow.transitioned'
                       AND EXISTS (
                         SELECT 1 FROM workflow_event_history h
                         WHERE h.tenant_id=d.tenant_id AND h.product_id=d.product_id AND h.branch_id=d.branch_id
                           AND h.subject_type=d.aggregate_type AND h.subject_id=d.aggregate_id
                           AND h.created_at BETWEEN DATE_SUB(d.created_at,INTERVAL 2 SECOND) AND DATE_ADD(d.created_at,INTERVAL 2 SECOND)
                       )
                     )";

        $where = '';
        $params = array_merge($scope, $scope, $scope);
        if ($query->from !== null && $query->to !== null) {
            $range = DashboardDateRange::forDates($query->from, $query->to);
            $where = ' WHERE activity.created_at>=? AND activity.created_at<?';
            $params[] = $range['start'];
            $params[] = $range['end'];
        }

        $total = (int) Database::scalar('SELECT COUNT(*) FROM (' . $events . ') activity' . $where, $params);
        $rows = Database::all(
            'SELECT activity.event_id,activity.event_key,activity.subject_type,activity.subject_id,
                    activity.actor_user_id,activity.created_at,activity.actor_name
             FROM (' . $events . ') activity' . $where . '
             ORDER BY activity.created_at DESC,activity.event_id DESC
             LIMIT ' . $query->perPage . ' OFFSET ' . $query->offset(),
            $params
        );

        foreach ($rows as &$row) {
            $row['title'] = self::eventTitle((string) $row['event_key']);
            $row['subject_label'] = self::subjectLabel((string) ($row['subject_type'] ?? ''));
            $row['actor_name'] = trim((string) ($row['actor_name'] ?? '')) ?: 'کاربر سیستم';
            $row['created_at_label'] = self::formatDate((string) $row['created_at']);
            $row['subject_id'] = $row['subject_id'] === null ? null : (int) $row['subject_id'];
            $row['event_id'] = (string) $row['event_id'];
        }
        unset($row);

        return [
            'state' => $rows === [] ? 'empty' : 'ready',
            'rows' => $rows,
            'meta' => [
                'page' => $query->page,
                'per_page' => $query->perPage,
                'total' => $total,
                'total_pages' => (int) ceil($total / $query->perPage),
                'from' => $query->from,
                'to' => $query->to,
                'timezone' => DashboardDateRange::TIMEZONE,
                'branch_id' => $context->branchId,
            ],
            'message' => $rows === [] ? 'در بازه انتخاب‌شده فعالیت قابل انتسابی برای این شعبه ثبت نشده است.' : null,
        ];
    }

    private static function eventTitle(string $key): string
    {
        $labels = [
            'dashboard.action.executed' => 'اجرای عملیات داشبورد',
            'restaurant.table.created' => 'ایجاد میز',
            'restaurant.table.status_changed' => 'تغییر وضعیت میز',
            'order.items.corrected' => 'اصلاح اقلام سفارش',
            'salon.appointment.created' => 'ثبت نوبت جدید',
            'salon.appointment.rescheduled' => 'زمان‌بندی مجدد نوبت',
            'salon.appointment.transition' => 'تغییر وضعیت نوبت',
            'salon.staff.shift.created' => 'ثبت برنامه کاری کارمند',
            'salon.staff.resource_linked' => 'اتصال کارمند به منابع سالن',
            'hospitality.kitchen.transition' => 'تغییر مرحله سفارش آشپزخانه',
            'education.student.created' => 'ثبت هنرجوی جدید',
            'education.student.updated' => 'ویرایش اطلاعات هنرجو',
            'education.student.archived' => 'بایگانی هنرجو',
            'education.class.transition' => 'تغییر وضعیت کلاس',
            'education.class.resources.linked' => 'اتصال منابع کلاس',
            'education.enrollment.created' => 'ثبت‌نام هنرجو',
            'education.enrollment.transferred' => 'انتقال ثبت‌نام هنرجو',
            'customer.status.changed' => 'تغییر وضعیت مشتری',
            'crm.operational_record.linked' => 'اتصال رکورد به پرونده مشتری',
            'inventory.stock.moved' => 'تغییر موجودی انبار',
            'inventory.recipe.saved' => 'ثبت دستور ساخت انبار',
            'inventory.recipe.consumed' => 'مصرف مواد اولیه',
            'inventory.production.recipe.saved' => 'ثبت دستور تولید',
            'inventory.production.completed' => 'تکمیل تولید',
            'workforce.staff.created' => 'ایجاد پروفایل نیروی انسانی',
            'laundry.items.registered' => 'ثبت اقلام خشکشویی',
            'laundry.item.transition' => 'تغییر وضعیت قلم خشکشویی',
            'industry.workflow.created' => 'ثبت رکورد صنفی',
            'industry.workflow.updated' => 'ویرایش رکورد صنفی',
            'industry.workflow.rescheduled' => 'زمان‌بندی مجدد عملیات',
            'industry.commerce.order.created' => 'ثبت سفارش صنفی',
            'industry.commerce.order.confirmed' => 'تأیید سفارش صنفی',
            'industry.commerce.order.fulfilled' => 'تکمیل سفارش صنفی',
            'industry.commerce.order.canceled' => 'لغو سفارش صنفی',
            'industry.commerce.order.returned' => 'ثبت مرجوعی سفارش',
            'industry.material_plan.saved' => 'ثبت برنامه مصرف مواد',
            'industry.materials.consumed' => 'ثبت مصرف مواد',
            'workflow.transitioned' => 'تغییر وضعیت گردش‌کار',
            'workflow.status.changed' => 'تغییر وضعیت گردش‌کار',
            'workflow.rescheduled' => 'زمان‌بندی مجدد گردش‌کار',
            'travel.departure.rescheduled' => 'تغییر زمان حرکت سفر',
            'travel.departure.transition' => 'تغییر وضعیت حرکت سفر',
            'hotel.housekeeping.transition' => 'تغییر وضعیت نظافت اتاق',
            'hotel.housekeeping.checkout_dirty' => 'ثبت نیاز به نظافت پس از خروج',
            'customer.contact_preference.changed' => 'تغییر ترجیح ارتباط با مشتری',
            'inventory.production.recipe.saved' => 'ثبت دستور تولید',
            'salon.appointment.rescheduled' => 'زمان‌بندی مجدد نوبت',
            'module.settings.updated' => 'به‌روزرسانی تنظیمات ماژول',
        ];

        return $labels[$key] ?? 'رویداد عملیاتی';
    }

    private static function subjectLabel(string $type): string
    {
        $labels = [
            'order' => 'سفارش',
            'salon_appointment' => 'نوبت',
            'kitchen_ticket' => 'تیکت آشپزخانه',
            'dining_table' => 'میز',
            'education_student' => 'هنرجو',
            'travel_departure' => 'حرکت سفر',
            'hotel_room_resource' => 'اتاق',
            'hotel_reservation' => 'رزرو اقامت',
            'laundry_order' => 'سفارش خشکشویی',
            'laundry_order_item' => 'قلم خشکشویی',
            'inventory_production_batch' => 'بچ تولید',
            'inventory_production_recipe' => 'دستور تولید',
            'inventory_recipe_consumption' => 'مصرف دستور ساخت',
            'education_class' => 'کلاس',
            'customer_profile' => 'مشتری',
            'bakery_custom_orders' => 'سفارش قنادی',
            'florist_orders' => 'سفارش گل',
            'cleaning_requests' => 'درخواست نظافت',
            'photography_projects' => 'پروژه عکاسی',
            'event_bookings' => 'رزرو رویداد',
            'service_work_orders' => 'دستورکار خدمات',
            'real_estate_listings' => 'فایل ملکی',
            'gym_memberships' => 'عضویت باشگاه',
            'apparel_variants' => 'تنوع کالا',
            'petshop_catalog_items' => 'کالای پت‌شاپ',
            'clinic_appointments' => 'نوبت کلینیک',
            'veterinary_appointments' => 'نوبت دامپزشکی',
            'auto_repair_work_orders' => 'دستورکار تعمیرگاه',
            'car_wash_queue' => 'صف کارواش',
            'travel_bookings' => 'رزرو سفر',
            'industry_material_recipe_headers' => 'برنامه مصرف مواد',
            'industry_material_consumptions' => 'مصرف مواد',
            'inventory_item' => 'قلم انبار',
            'inventory_recipe' => 'دستور ساخت',
            'staff_profile' => 'کارمند',
            'salon_staff' => 'کارمند سالن',
            'booking' => 'رزرو',
            'industry_commerce_order' => 'سفارش صنفی',
            'dashboard_action' => 'عملیات داشبورد',
            'module' => 'ماژول',
        ];

        return $labels[$type] ?? ($type !== '' ? $type : 'رویداد');
    }

    private static function formatDate(string $value): string
    {
        try {
            return (new \DateTimeImmutable($value, DashboardDateRange::timezone()))
                ->setTimezone(DashboardDateRange::timezone())
                ->format('Y/m/d H:i');
        } catch (\Throwable) {
            return $value;
        }
    }
}
