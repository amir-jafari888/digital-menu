<?php
declare(strict_types=1);

namespace App\Dashboard;

use App\Core\Database;
use App\Core\TenantContext;

/**
 * Registers the small, explicit set of dashboard data providers.
 * Every query is scoped by tenant + product + exact branch.
 */
final class DashboardWidgetProviderRegistry
{
    public static function create(): WidgetEngine
    {
        $engine = new WidgetEngine();
        $engine->register('stat', [self::class, 'stat']);
        $engine->register('chart', [self::class, 'chart']);
        $engine->register('activity', [self::class, 'activity']);
        $engine->register('table', [self::class, 'table']);

        return $engine;
    }

    /** @param array<string,mixed> $widget @return array<string,mixed> */
    public static function stat(TenantContext $context, array $widget): array
    {
        $id = (string) ($widget['id'] ?? '');

        if ($id === 'today-orders') {
            $value = (int) Database::scalar(
                "SELECT COUNT(*) FROM orders
                 WHERE tenant_id=? AND saas_product_id=? AND branch_id=?
                   AND placed_at>=CURDATE()
                   AND placed_at<DATE_ADD(CURDATE(), INTERVAL 1 DAY)
                   AND status<>'canceled'",
                [$context->tenantId, $context->productId, $context->branchId]
            );

            return ['value' => $value, 'unit' => 'سفارش'];
        }

        if ($id === 'today-appointments') {
            $value = (int) Database::scalar(
                "SELECT COUNT(*) FROM salon_appointments
                 WHERE tenant_id=? AND product_id=? AND branch_id=?
                   AND starts_at>=CURDATE()
                   AND starts_at<DATE_ADD(CURDATE(), INTERVAL 1 DAY)
                   AND status<>'canceled'",
                [$context->tenantId, $context->productId, $context->branchId]
            );

            return ['value' => $value, 'unit' => 'نوبت'];
        }

        if (in_array($id, ['today-sales', 'today-revenue'], true)) {
            return self::unavailable('نمایش شاخص مالی تا تصویب قرارداد مالی منوچی غیرفعال است.');
        }

        return self::unavailable('برای این شاخص هنوز Data Provider ثبت نشده است.');
    }

    /** @param array<string,mixed> $widget @return array<string,mixed> */
    public static function chart(TenantContext $context, array $widget): array
    {
        $id = (string) ($widget['id'] ?? '');

        if ($id === 'sales-trend') {
            return self::unavailable('نمودار مالی تا تصویب قرارداد مالی منوچی غیرفعال است.');
        }

        if ($id !== 'appointment-trend') {
            return self::unavailable('برای این نمودار هنوز Data Provider ثبت نشده است.');
        }

        $rows = Database::all(
            "SELECT DATE(starts_at) AS day, COUNT(*) AS total
             FROM salon_appointments
             WHERE tenant_id=? AND product_id=? AND branch_id=?
               AND starts_at>=DATE_SUB(CURDATE(), INTERVAL 6 DAY)
               AND starts_at<DATE_ADD(CURDATE(), INTERVAL 1 DAY)
               AND status<>'canceled'
             GROUP BY DATE(starts_at)
             ORDER BY day ASC",
            [$context->tenantId, $context->productId, $context->branchId]
        );

        $points = array_map(
            static fn (array $row): array => [
                'label' => (string) $row['day'],
                'value' => (int) $row['total'],
            ],
            $rows
        );

        return $points === []
            ? self::empty('در بازه انتخاب‌شده نوبتی ثبت نشده است.')
            : ['points' => $points];
    }

    /** @param array<string,mixed> $widget @return array<string,mixed> */
    public static function activity(TenantContext $context, array $widget): array
    {
        return self::unavailable('اتصال جریان فعالیت‌ها به رویدادهای محصول هنوز تکمیل نشده است.');
    }

    /** @param array<string,mixed> $widget @return array<string,mixed> */
    public static function table(TenantContext $context, array $widget): array
    {
        $id = (string) ($widget['id'] ?? '');

        if ($id === 'orders-table') {
            $rows = Database::all(
                'SELECT code,status,placed_at
                 FROM orders
                 WHERE tenant_id=? AND saas_product_id=? AND branch_id=?
                 ORDER BY placed_at DESC,id DESC LIMIT 8',
                [$context->tenantId, $context->productId, $context->branchId]
            );

            $statusLabels = [
                'pending' => 'در انتظار تأیید',
                'confirmed' => 'تأیید شده',
                'preparing' => 'در حال آماده‌سازی',
                'ready' => 'آماده تحویل',
                'completed' => 'تکمیل شده',
                'canceled' => 'لغو شده',
            ];

            foreach ($rows as &$row) {
                $row['status'] = $statusLabels[(string) $row['status']] ?? 'نامشخص';
            }
            unset($row);

            return $rows === []
                ? self::empty('هنوز سفارشی در این شعبه ثبت نشده است.')
                : [
                    'columns' => ['code' => 'کد سفارش', 'status' => 'وضعیت', 'placed_at' => 'زمان ثبت'],
                    'rows' => $rows,
                ];
        }

        if ($id === 'appointments-table') {
            $rows = Database::all(
                'SELECT id,status,starts_at,ends_at
                 FROM salon_appointments
                 WHERE tenant_id=? AND product_id=? AND branch_id=?
                 ORDER BY starts_at DESC,id DESC LIMIT 8',
                [$context->tenantId, $context->productId, $context->branchId]
            );

            $statusLabels = [
                'pending' => 'در انتظار',
                'confirmed' => 'تأیید شده',
                'completed' => 'تکمیل شده',
                'canceled' => 'لغو شده',
                'no_show' => 'عدم مراجعه',
            ];

            foreach ($rows as &$row) {
                $row['status'] = $statusLabels[(string) $row['status']] ?? 'نامشخص';
            }
            unset($row);

            return $rows === []
                ? self::empty('هنوز نوبتی در این شعبه ثبت نشده است.')
                : [
                    'columns' => ['id' => 'شناسه', 'status' => 'وضعیت', 'starts_at' => 'شروع', 'ends_at' => 'پایان'],
                    'rows' => $rows,
                ];
        }

        return self::unavailable('برای این جدول هنوز Data Provider ثبت نشده است.');
    }

    /** @return array<string,mixed> */
    private static function unavailable(string $message): array
    {
        return ['_state' => 'unavailable', 'message' => $message];
    }

    /** @return array<string,mixed> */
    private static function empty(string $message): array
    {
        return ['_state' => 'empty', 'message' => $message];
    }
}
