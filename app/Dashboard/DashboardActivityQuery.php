<?php
declare(strict_types=1);

namespace App\Dashboard;

use App\Core\Database;
use App\Core\TenantContext;

/**
 * Read-only activity query over the existing audit event stream.
 * Legacy rows are included only when their payload proves product + branch ownership.
 */
final class DashboardActivityQuery
{
    /** @return array{state:string,rows:list<array<string,mixed>>,meta:array<string,mixed>,message:?string} */
    public function fetch(TenantContext $context, DashboardDataQuery $query): array
    {
        if ($context->tenantId < 1 || $context->productId < 1 || $context->branchId < 0) {
            throw new \DomainException('A valid tenant, product and branch context is required.');
        }

        $where = "ae.tenant_id=? AND CAST(JSON_UNQUOTE(JSON_EXTRACT(ae.payload_json,'$.product_id')) AS UNSIGNED)=? AND CAST(JSON_UNQUOTE(JSON_EXTRACT(ae.payload_json,'$.branch_id')) AS UNSIGNED)=?";
        $params = [$context->tenantId, $context->productId, $context->branchId];
        $range = null;
        if ($query->from !== null && $query->to !== null) {
            $range = DashboardDateRange::forDates($query->from, $query->to);
            $where .= ' AND ae.created_at>=? AND ae.created_at<?';
            $params[] = $range['start'];
            $params[] = $range['end'];
        }

        $total = (int) Database::scalar('SELECT COUNT(*) FROM audit_events ae WHERE ' . $where, $params);
        $rows = Database::all(
            'SELECT ae.id,ae.event_key,ae.subject_type,ae.subject_id,ae.actor_user_id,ae.created_at,u.name AS actor_name
             FROM audit_events ae
             LEFT JOIN users u ON u.id=ae.actor_user_id
             WHERE ' . $where . '
             ORDER BY ae.created_at DESC,ae.id DESC
             LIMIT ' . $query->perPage . ' OFFSET ' . $query->offset(),
            $params
        );

        foreach ($rows as &$row) {
            $row['title'] = self::eventTitle((string) $row['event_key']);
            $row['subject_label'] = self::subjectLabel((string) ($row['subject_type'] ?? ''));
            $row['actor_name'] = trim((string) ($row['actor_name'] ?? '')) ?: 'کاربر سیستم';
            $row['created_at_label'] = self::formatDate((string) $row['created_at']);
            $row['subject_id'] = $row['subject_id'] === null ? null : (int) $row['subject_id'];
            $row['id'] = (int) $row['id'];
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
            'order.items.corrected' => 'اصلاح اقلام سفارش',
            'salon.appointment.transition' => 'تغییر وضعیت نوبت',
            'salon.staff.resource_linked' => 'اتصال کارمند به منابع سالن',
            'hospitality.kitchen.transition' => 'تغییر مرحله سفارش آشپزخانه',
            'education.class.transition' => 'تغییر وضعیت کلاس',
            'education.class.resources.linked' => 'اتصال منابع کلاس',
            'customer.status.changed' => 'تغییر وضعیت مشتری',
            'crm.operational_record.linked' => 'اتصال رکورد به پرونده مشتری',
            'inventory.stock.moved' => 'تغییر موجودی انبار',
            'inventory.recipe.saved' => 'ثبت دستور ساخت انبار',
            'inventory.recipe.consumed' => 'مصرف مواد اولیه',
            'inventory.production.completed' => 'تکمیل تولید',
            'workforce.staff.created' => 'ایجاد پروفایل نیروی انسانی',
            'laundry.items.registered' => 'ثبت اقلام خشکشویی',
            'industry.workflow.rescheduled' => 'زمان‌بندی مجدد عملیات',
            'industry.commerce.order.created' => 'ثبت سفارش صنفی',
            'industry.commerce.order.returned' => 'ثبت مرجوعی سفارش',
            'industry.material_plan.saved' => 'ثبت برنامه مصرف مواد',
            'industry.materials.consumed' => 'ثبت مصرف مواد',
            'workflow.transitioned' => 'تغییر وضعیت گردش‌کار',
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
            'education_class' => 'کلاس',
            'customer_profile' => 'مشتری',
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
