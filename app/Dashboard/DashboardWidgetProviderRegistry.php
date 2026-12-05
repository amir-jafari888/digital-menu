<?php
declare(strict_types=1);

namespace App\Dashboard;

use App\Core\Database;
use App\Core\Request;
use App\Core\TenantContext;

/**
 * Explicit, product-aware dashboard providers.
 * Table/column identifiers are a source-controlled whitelist. Every record
 * query is scoped by tenant + product + exact branch and avoids personal or
 * financial columns.
 */
final class DashboardWidgetProviderRegistry
{
    /**
     * @var array<string,array{table:string,product_column:string,date_column:string,code_expression:string,unit:string,date_label?:string}>
     */
    private const RECORD_CONFIG = [
        'cafe-management' => ['table' => 'orders', 'product_column' => 'saas_product_id', 'date_column' => 'placed_at', 'code_expression' => 'code', 'unit' => 'سفارش'],
        'education-management' => ['table' => 'education_students', 'product_column' => 'product_id', 'date_column' => 'created_at', 'code_expression' => "COALESCE(NULLIF(student_code,''),CONCAT('ST-',id))", 'unit' => 'هنرجو'],
        'gym-management' => ['table' => 'gym_memberships', 'product_column' => 'product_id', 'date_column' => 'created_at', 'code_expression' => 'code', 'unit' => 'عضویت'],
        'clinic-management' => ['table' => 'clinic_appointments', 'product_column' => 'product_id', 'date_column' => 'starts_at', 'code_expression' => 'code', 'unit' => 'نوبت', 'date_label' => 'زمان نوبت'],
        'apparel-management' => ['table' => 'apparel_variants', 'product_column' => 'product_id', 'date_column' => 'created_at', 'code_expression' => 'code', 'unit' => 'تنوع کالا'],
        'real-estate-management' => ['table' => 'real_estate_listings', 'product_column' => 'product_id', 'date_column' => 'created_at', 'code_expression' => 'code', 'unit' => 'فایل'],
        'travel-agency-management' => ['table' => 'travel_bookings', 'product_column' => 'product_id', 'date_column' => 'created_at', 'code_expression' => 'code', 'unit' => 'رزرو'],
        'hotel-management' => ['table' => 'hotel_reservations', 'product_column' => 'product_id', 'date_column' => 'created_at', 'code_expression' => 'code', 'unit' => 'رزرو'],
        'auto-repair-management' => ['table' => 'auto_repair_work_orders', 'product_column' => 'product_id', 'date_column' => 'created_at', 'code_expression' => 'code', 'unit' => 'دستورکار'],
        'car-wash-management' => ['table' => 'car_wash_queue', 'product_column' => 'product_id', 'date_column' => 'created_at', 'code_expression' => 'code', 'unit' => 'خودرو'],
        'pet-shop-management' => ['table' => 'petshop_catalog_items', 'product_column' => 'product_id', 'date_column' => 'created_at', 'code_expression' => 'code', 'unit' => 'کالا'],
        'veterinary-management' => ['table' => 'veterinary_appointments', 'product_column' => 'product_id', 'date_column' => 'starts_at', 'code_expression' => 'code', 'unit' => 'نوبت', 'date_label' => 'زمان نوبت'],
        'bakery-management' => ['table' => 'bakery_custom_orders', 'product_column' => 'product_id', 'date_column' => 'created_at', 'code_expression' => 'code', 'unit' => 'سفارش'],
        'florist-management' => ['table' => 'florist_orders', 'product_column' => 'product_id', 'date_column' => 'created_at', 'code_expression' => 'code', 'unit' => 'سفارش'],
        'laundry-management' => ['table' => 'laundry_orders', 'product_column' => 'product_id', 'date_column' => 'created_at', 'code_expression' => 'code', 'unit' => 'پذیرش'],
        'cleaning-management' => ['table' => 'cleaning_requests', 'product_column' => 'product_id', 'date_column' => 'created_at', 'code_expression' => 'code', 'unit' => 'درخواست'],
        'photography-management' => ['table' => 'photography_projects', 'product_column' => 'product_id', 'date_column' => 'created_at', 'code_expression' => 'code', 'unit' => 'پروژه'],
        'event-venue-management' => ['table' => 'event_bookings', 'product_column' => 'product_id', 'date_column' => 'created_at', 'code_expression' => 'code', 'unit' => 'رزرو'],
        'field-service-management' => ['table' => 'service_work_orders', 'product_column' => 'product_id', 'date_column' => 'created_at', 'code_expression' => 'code', 'unit' => 'دستورکار'],
    ];

    public static function create(string $product): WidgetEngine
    {
        $engine = new WidgetEngine();
        $engine->register('stat', static fn (TenantContext $context, array $widget): array => self::stat($product, $context, $widget));
        $engine->register('chart', static fn (TenantContext $context, array $widget): array => self::chart($product, $context, $widget));
        $engine->register('activity', [self::class, 'activity']);
        $engine->register('table', static fn (TenantContext $context, array $widget): array => self::table($product, $context, $widget));

        return $engine;
    }

    /** @return list<string> */
    public static function supportedRecordProducts(): array
    {
        return array_keys(self::RECORD_CONFIG);
    }

    /** @param array<string,mixed> $widget @return array<string,mixed> */
    private static function stat(string $product, TenantContext $context, array $widget): array
    {
        $id = (string) ($widget['id'] ?? '');

        if ($id === 'today-orders' && $product === 'restaurant-management') {
            $selectedRange = self::selectedDateRange();
            $range = $selectedRange ?? DashboardDateRange::day();
            $sql = "SELECT COUNT(*) FROM orders
                    WHERE tenant_id=? AND saas_product_id=? AND branch_id=?
                      AND placed_at>=? AND placed_at<? AND status<>'canceled'";
            $params = [$context->tenantId, $context->productId, $context->branchId];
            $value = (int) Database::scalar($sql, array_merge($params, [$range['start'], $range['end']]));
            $previous = self::previousPeriodRange($range);
            $previousValue = (int) Database::scalar($sql, array_merge($params, [$previous['start'], $previous['end']]));

            return ['value' => $value, 'unit' => 'سفارش', 'previous_value' => $previousValue, 'period' => $selectedRange === null ? 'today' : 'selected_range'];
        }

        if ($id === 'today-appointments' && $product === 'salon-management') {
            $selectedRange = self::selectedDateRange();
            $range = $selectedRange ?? DashboardDateRange::day();
            $sql = "SELECT COUNT(*) FROM salon_appointments
                    WHERE tenant_id=? AND product_id=? AND branch_id=?
                      AND starts_at>=? AND starts_at<? AND status<>'canceled'";
            $params = [$context->tenantId, $context->productId, $context->branchId];
            $value = (int) Database::scalar($sql, array_merge($params, [$range['start'], $range['end']]));
            $previous = self::previousPeriodRange($range);
            $previousValue = (int) Database::scalar($sql, array_merge($params, [$previous['start'], $previous['end']]));

            return ['value' => $value, 'unit' => 'نوبت', 'previous_value' => $previousValue, 'period' => $selectedRange === null ? 'today' : 'selected_range'];
        }

        if (in_array($id, ['today-sales', 'today-revenue'], true)) {
            return self::unavailable('نمایش شاخص مالی تا تصویب قرارداد مالی منوچی غیرفعال است.');
        }

        if ($id === 'today-records') {
            $selectedRange = self::selectedDateRange();
            $range = $selectedRange ?? DashboardDateRange::day();
            $config = self::recordConfig($product);
            if ($config === null) {
                return self::unavailable('برای این محصول هنوز Data Provider ثبت نشده است.');
            }

            $sql = 'SELECT COUNT(*) FROM ' . $config['table'] . '
                    WHERE tenant_id=? AND ' . $config['product_column'] . '=? AND branch_id=?
                      AND ' . $config['date_column'] . '>=? AND ' . $config['date_column'] . '<?';
            $params = [$context->tenantId, $context->productId, $context->branchId];
            $value = (int) Database::scalar($sql, array_merge($params, [$range['start'], $range['end']]));
            $previous = self::previousPeriodRange($range);
            $previousValue = (int) Database::scalar($sql, array_merge($params, [$previous['start'], $previous['end']]));

            return ['value' => $value, 'unit' => $config['unit'], 'previous_value' => $previousValue, 'period' => $selectedRange === null ? 'today' : 'selected_range'];
        }

        return self::unavailable('برای این شاخص هنوز Data Provider ثبت نشده است.');
    }

    /** @param array<string,mixed> $widget @return array<string,mixed> */
    private static function chart(string $product, TenantContext $context, array $widget): array
    {
        $id = (string) ($widget['id'] ?? '');

        if ($id === 'sales-trend') {
            return self::unavailable('نمودار مالی تا تصویب قرارداد مالی منوچی غیرفعال است.');
        }

        if ($id === 'appointment-trend' && $product === 'salon-management') {
            $range = self::selectedDateRange() ?? DashboardDateRange::trailingDays(7);
            $rows = Database::all(
                "SELECT DATE(starts_at) AS day, COUNT(*) AS total
                 FROM salon_appointments
                 WHERE tenant_id=? AND product_id=? AND branch_id=?
                   AND starts_at>=?
                   AND starts_at<?
                   AND status<>'canceled'
                 GROUP BY DATE(starts_at)
                 ORDER BY day ASC",
                [$context->tenantId, $context->productId, $context->branchId, $range['start'], $range['end']]
            );

            return self::chartPoints($rows, 'در بازه انتخاب‌شده نوبتی ثبت نشده است.');
        }

        if ($id !== 'records-trend') {
            return self::unavailable('برای این نمودار هنوز Data Provider ثبت نشده است.');
        }

        $config = self::recordConfig($product);
        if ($config === null) {
            return self::unavailable('برای این محصول هنوز Data Provider ثبت نشده است.');
        }

        $range = self::selectedDateRange() ?? DashboardDateRange::trailingDays(7);
        $rows = Database::all(
            'SELECT DATE(' . $config['date_column'] . ') AS day, COUNT(*) AS total
             FROM ' . $config['table'] . '
             WHERE tenant_id=? AND ' . $config['product_column'] . '=? AND branch_id=?
               AND ' . $config['date_column'] . '>=?
               AND ' . $config['date_column'] . '<?
             GROUP BY DATE(' . $config['date_column'] . ')
             ORDER BY day ASC',
            [$context->tenantId, $context->productId, $context->branchId, $range['start'], $range['end']]
        );

        return self::chartPoints($rows, 'در بازه انتخاب‌شده رکوردی ثبت نشده است.');
    }

    /** @param array<string,mixed> $widget @return array<string,mixed> */
    public static function activity(TenantContext $context, array $widget): array
    {
        try {
            $range = self::selectedDateRange();
            $page = Request::query('activity_page', '1');
            $query = DashboardDataQuery::fromArray([
                'from' => $range === null ? null : substr($range['start'], 0, 10),
                'to' => $range === null ? null : (new \DateTimeImmutable($range['end'], DashboardDateRange::timezone()))->modify('-1 day')->format('Y-m-d'),
                'page' => $page,
                'per_page' => 10,
            ]);
            $result = (new DashboardActivityQuery())->fetch($context, $query);
            return [
                'items' => $result['rows'],
                'pagination' => $result['meta'],
                'message' => $result['message'],
            ];
        } catch (\InvalidArgumentException $error) {
            return self::unavailable('فیلتر تاریخ یا شماره صفحه معتبر نیست.');
        }
    }

    /** @param array<string,mixed> $widget @return array<string,mixed> */
    private static function table(string $product, TenantContext $context, array $widget): array
    {
        $id = (string) ($widget['id'] ?? '');

        if ($id === 'orders-table' && $product === 'restaurant-management') {
            $rows = Database::all(
                'SELECT code,status,placed_at
                 FROM orders
                 WHERE tenant_id=? AND saas_product_id=? AND branch_id=?
                 ORDER BY placed_at DESC,id DESC LIMIT 8',
                [$context->tenantId, $context->productId, $context->branchId]
            );

            self::translateStatuses($rows);

            return $rows === []
                ? self::empty('هنوز سفارشی در این شعبه ثبت نشده است.')
                : [
                    'columns' => ['code' => 'کد سفارش', 'status' => 'وضعیت', 'placed_at' => 'زمان ثبت'],
                    'rows' => $rows,
                ];
        }

        if ($id === 'appointments-table' && $product === 'salon-management') {
            $rows = Database::all(
                'SELECT id,status,starts_at,ends_at
                 FROM salon_appointments
                 WHERE tenant_id=? AND product_id=? AND branch_id=?
                 ORDER BY starts_at DESC,id DESC LIMIT 8',
                [$context->tenantId, $context->productId, $context->branchId]
            );

            self::translateStatuses($rows);

            return $rows === []
                ? self::empty('هنوز نوبتی در این شعبه ثبت نشده است.')
                : [
                    'columns' => ['id' => 'شناسه', 'status' => 'وضعیت', 'starts_at' => 'شروع', 'ends_at' => 'پایان'],
                    'rows' => $rows,
                ];
        }

        if ($product === 'education-management' && $id === 'courses-table') {
            try {
                $rows = array_slice((new \App\Services\EducationService())->courses($context), 0, 8);
                self::translateStatuses($rows);
                return $rows === [] ? self::empty('هنوز دوره‌ای تعریف نشده است.') : [
                    'columns' => ['code' => 'کد دوره', 'title' => 'عنوان', 'duration_weeks' => 'مدت (هفته)', 'price' => 'شهریه', 'status' => 'وضعیت'],
                    'rows' => $rows,
                ];
            } catch (\DomainException) { return self::unavailable('دسترسی مشاهده دوره‌ها فعال نیست.'); }
        }
        if ($product === 'education-management' && $id === 'classes-table') {
            try {
                $rows = array_slice((new \App\Services\EducationService())->classes($context), 0, 8);
                self::translateStatuses($rows);
                return $rows === [] ? self::empty('هنوز کلاسی در این شعبه تعریف نشده است.') : [
                    'columns' => ['course_title' => 'دوره', 'title' => 'کلاس', 'instructor_name' => 'مدرس', 'starts_at' => 'شروع', 'ends_at' => 'پایان', 'capacity' => 'ظرفیت', 'enrolled_count' => 'ثبت‌نام‌شده', 'status' => 'وضعیت'],
                    'rows' => $rows,
                ];
            } catch (\DomainException) { return self::unavailable('دسترسی مشاهده کلاس‌ها فعال نیست.'); }
        }
        if ($product === 'education-management' && $id === 'attendance-table') {
            $rows = Database::all(
                'SELECT a.id,cl.title AS class_title,s.full_name,a.session_date,a.status,a.note
                 FROM education_attendance a
                 JOIN education_classes cl ON cl.id=a.class_id AND cl.tenant_id=a.tenant_id AND cl.product_id=a.product_id
                 JOIN education_students s ON s.id=a.student_id AND s.tenant_id=a.tenant_id AND s.product_id=a.product_id
                 WHERE a.tenant_id=? AND a.product_id=? AND cl.branch_id=? AND s.branch_id IN (0,?)
                 ORDER BY a.session_date DESC,a.id DESC LIMIT 8',
                [$context->tenantId,$context->productId,$context->branchId,$context->branchId]
            );
            self::translateStatuses($rows);
            return $rows === [] ? self::empty('هنوز سابقه حضور و غیابی ثبت نشده است.') : [
                'columns' => ['class_title' => 'کلاس', 'full_name' => 'هنرجو', 'session_date' => 'تاریخ جلسه', 'status' => 'وضعیت حضور', 'note' => 'یادداشت'],
                'rows' => $rows,
            ];
        }

        if ($product === 'education-management' && $id === 'enrollments-table') {
            $rows = Database::all(
                'SELECT e.id,s.full_name,cl.title AS class_title,e.status,e.enrolled_at
                 FROM education_enrollments e
                 JOIN education_classes cl ON cl.id=e.class_id AND cl.tenant_id=e.tenant_id AND cl.product_id=e.product_id
                 JOIN education_students s ON s.id=e.student_id AND s.tenant_id=e.tenant_id AND s.product_id=e.product_id
                 WHERE e.tenant_id=? AND e.product_id=? AND cl.branch_id=? AND s.branch_id IN (0,?)
                 ORDER BY e.id DESC LIMIT 8',
                [$context->tenantId,$context->productId,$context->branchId,$context->branchId]
            );
            self::translateStatuses($rows);
            return $rows === [] ? self::empty('هنوز ثبت‌نامی در این شعبه وجود ندارد.') : [
                'columns' => ['id' => 'شناسه', 'full_name' => 'هنرجو', 'class_title' => 'کلاس', 'status' => 'وضعیت', 'enrolled_at' => 'زمان ثبت‌نام'],
                'rows' => $rows,
            ];
        }

        if ($id === 'records-table') {
            $config = self::recordConfig($product);
            if ($config === null) {
                return self::unavailable('برای این محصول هنوز Data Provider ثبت نشده است.');
            }

            $rows = Database::all(
                'SELECT ' . $config['code_expression'] . ' AS code,status,' . $config['date_column'] . ' AS created_at
                 FROM ' . $config['table'] . '
                 WHERE tenant_id=? AND ' . $config['product_column'] . '=? AND branch_id=?
                 ORDER BY ' . $config['date_column'] . ' DESC,id DESC LIMIT 8',
                [$context->tenantId, $context->productId, $context->branchId]
            );

            self::translateStatuses($rows);

            return $rows === []
                ? self::empty('هنوز رکوردی در این شعبه ثبت نشده است.')
                : [
                    'columns' => ['code' => 'شناسه', 'status' => 'وضعیت', 'created_at' => (string) ($config['date_label'] ?? 'زمان ثبت')],
                    'rows' => $rows,
                ];
        }

        return self::unavailable('برای این جدول هنوز Data Provider ثبت نشده است.');
    }

    /** @param list<array<string,mixed>> $rows */
    private static function translateStatuses(array &$rows): void
    {
        $labels = [
            'active' => 'فعال',
            'inactive' => 'غیرفعال',
            'archived' => 'بایگانی',
            'pending' => 'در انتظار',
            'confirmed' => 'تأیید شده',
            'completed' => 'تکمیل شده',
            'canceled' => 'لغو شده',
            'draft' => 'پیش‌نویس',
            'published' => 'منتشر شده',
            'reserved' => 'رزرو شده',
            'sold' => 'فروخته شده',
            'rented' => 'اجاره داده شده',
            'expired' => 'منقضی',
            'suspended' => 'تعلیق',
            'queued' => 'در صف',
            'washing' => 'در حال شست‌وشو',
            'quality_check' => 'کنترل کیفیت',
            'ready' => 'آماده',
            'received' => 'دریافت شده',
            'sorting' => 'تفکیک',
            'drying' => 'در حال خشک‌کردن',
            'ironing' => 'در حال اتوکشی',
            'delivered' => 'تحویل شده',
            'requested' => 'درخواست شده',
            'scheduled' => 'زمان‌بندی شده',
            'assigned' => 'تخصیص یافته',
            'in_progress' => 'در حال انجام',
            'blocked' => 'متوقف',
            'inspecting' => 'در حال بررسی',
            'awaiting_approval' => 'در انتظار تأیید',
            'approved' => 'تأیید شده',
            'preparing' => 'در حال آماده‌سازی',
            'out_for_delivery' => 'در مسیر تحویل',
            'in_production' => 'در حال تولید',
            'inquiry' => 'استعلام',
            'quoted' => 'قیمت‌گذاری شده',
            'checked_in' => 'پذیرش شده',
            'checked_out' => 'تسویه خروج',
            'present' => 'حاضر',
            'absent' => 'غایب',
            'late' => 'با تأخیر',
            'excused' => 'موجه',
            'no_show' => 'عدم مراجعه',
        ];

        foreach ($rows as &$row) {
            if (isset($row['status'])) {
                $row['status'] = $labels[(string) $row['status']] ?? (string) $row['status'];
            }
        }
        unset($row);
    }

    /** @return array{start:string,end:string}|null */
    private static function selectedDateRange(): ?array
    {
        $from = Request::query('dashboard_from');
        $to = Request::query('dashboard_to');
        if (($from === '') !== ($to === '')) {
            throw new \InvalidArgumentException('Both dashboard date filters are required.');
        }
        if ($from === '') return null;
        $range = DashboardDateRange::forDates($from, $to);
        $days = (int) (new \DateTimeImmutable($range['start'], DashboardDateRange::timezone()))
            ->diff(new \DateTimeImmutable($range['end'], DashboardDateRange::timezone()))->days;
        if ($days > 366) throw new \InvalidArgumentException('Dashboard date range cannot exceed 366 days.');
        return $range;
    }

    /** @param array{start:string,end:string} $current @return array{start:string,end:string} */
    private static function previousPeriodRange(array $current): array
    {
        $start = new \DateTimeImmutable($current['start'], DashboardDateRange::timezone());
        $end = new \DateTimeImmutable($current['end'], DashboardDateRange::timezone());
        $days = max(1, (int) $start->diff($end)->days);
        $previousStart = $start->modify('-' . $days . ' days');
        return ['start' => $previousStart->format('Y-m-d H:i:s'), 'end' => $current['start']];
    }

    /** @param list<array<string,mixed>> $rows @return array<string,mixed> */
    private static function chartPoints(array $rows, string $emptyMessage): array
    {
        $points = array_map(
            static fn (array $row): array => [
                'label' => (string) $row['day'],
                'value' => (int) $row['total'],
            ],
            $rows
        );

        return $points === []
            ? self::empty($emptyMessage)
            : ['points' => $points];
    }

    /** @return array<string,mixed>|null */
    private static function recordConfig(string $product): ?array
    {
        return self::RECORD_CONFIG[$product] ?? null;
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
