<?php
declare(strict_types=1);

namespace App\Dashboard;

use App\Core\Database;
use App\Core\TenantContext;

/**
 * Safe read-only provider for the 19 non-pilot vertical record lists.
 * Identifiers and selected fields are source-controlled; tenant, product and
 * exact selected branch are mandatory predicates on every query.
 */
final class DashboardRecordDataProvider implements DashboardDataProviderInterface
{
    /** @var array<string,array{table:string,product_column:string,date_column:string,code_expression:string,unit:string}> */
    private const CONFIG = [
        'cafe-management' => ['table'=>'orders','product_column'=>'saas_product_id','date_column'=>'placed_at','code_expression'=>'code','unit'=>'سفارش'],
        'education-management' => ['table'=>'education_students','product_column'=>'product_id','date_column'=>'created_at','code_expression'=>"COALESCE(NULLIF(student_code,''),CONCAT('ST-',id))",'unit'=>'هنرجو'],
        'gym-management' => ['table'=>'gym_memberships','product_column'=>'product_id','date_column'=>'created_at','code_expression'=>'code','unit'=>'عضویت'],
        'clinic-management' => ['table'=>'clinic_appointments','product_column'=>'product_id','date_column'=>'starts_at','code_expression'=>'code','unit'=>'نوبت'],
        'apparel-management' => ['table'=>'apparel_variants','product_column'=>'product_id','date_column'=>'created_at','code_expression'=>'code','unit'=>'تنوع کالا'],
        'real-estate-management' => ['table'=>'real_estate_listings','product_column'=>'product_id','date_column'=>'created_at','code_expression'=>'code','unit'=>'فایل'],
        'travel-agency-management' => ['table'=>'travel_departures','product_column'=>'product_id','date_column'=>'departure_at','code_expression'=>'code','unit'=>'حرکت'],
        'hotel-management' => ['table'=>'hotel_reservations','product_column'=>'product_id','date_column'=>'created_at','code_expression'=>'code','unit'=>'رزرو'],
        'auto-repair-management' => ['table'=>'auto_repair_work_orders','product_column'=>'product_id','date_column'=>'created_at','code_expression'=>'code','unit'=>'دستورکار'],
        'car-wash-management' => ['table'=>'car_wash_queue','product_column'=>'product_id','date_column'=>'created_at','code_expression'=>'code','unit'=>'خودرو'],
        'pet-shop-management' => ['table'=>'petshop_catalog_items','product_column'=>'product_id','date_column'=>'created_at','code_expression'=>'code','unit'=>'کالا'],
        'veterinary-management' => ['table'=>'veterinary_appointments','product_column'=>'product_id','date_column'=>'starts_at','code_expression'=>'code','unit'=>'نوبت'],
        'bakery-management' => ['table'=>'bakery_custom_orders','product_column'=>'product_id','date_column'=>'created_at','code_expression'=>'code','unit'=>'سفارش'],
        'florist-management' => ['table'=>'florist_orders','product_column'=>'product_id','date_column'=>'created_at','code_expression'=>'code','unit'=>'سفارش'],
        'laundry-management' => ['table'=>'laundry_orders','product_column'=>'product_id','date_column'=>'created_at','code_expression'=>'code','unit'=>'پذیرش'],
        'cleaning-management' => ['table'=>'cleaning_requests','product_column'=>'product_id','date_column'=>'created_at','code_expression'=>'code','unit'=>'درخواست'],
        'photography-management' => ['table'=>'photography_projects','product_column'=>'product_id','date_column'=>'created_at','code_expression'=>'code','unit'=>'پروژه'],
        'event-venue-management' => ['table'=>'event_bookings','product_column'=>'product_id','date_column'=>'created_at','code_expression'=>'code','unit'=>'رزرو'],
        'field-service-management' => ['table'=>'service_work_orders','product_column'=>'product_id','date_column'=>'created_at','code_expression'=>'code','unit'=>'دستورکار'],
    ];

    public function supports(string $product): bool
    {
        return isset(self::CONFIG[$product]);
    }

    public function fetch(string $product, TenantContext $context, DashboardDataQuery $query): DashboardDataResult
    {
        if (!$this->supports($product)) {
            return DashboardDataResult::unavailable('No generic record provider is registered for this product.');
        }
        if ($context->tenantId < 1 || $context->productId < 1) {
            throw new \DomainException('A tenant and product context are required.');
        }
        if ($context->branchId < 1) {
            return DashboardDataResult::unavailable('Select an accessible branch to view its dashboard data.');
        }
        $contextProduct = $this->productSlugForContext($context);
        if ($contextProduct !== $product) {
            throw new \DomainException('Requested dashboard product does not match the authorized product context.');
        }
        $config = self::CONFIG[$product] ?? null;
        if ($config === null) {
            return DashboardDataResult::unavailable('No generic record provider is registered for this product.');
        }
        if ($context->tenantId < 1 || $context->productId < 1 || $context->branchId < 1) {
            throw new \DomainException('A tenant, product and explicitly selected branch are required.');
        }

        $where = 'tenant_id=? AND ' . $config['product_column'] . '=? AND branch_id=?';
        $params = [$context->tenantId, $context->productId, $context->branchId];
        $range = null;
        if ($query->from !== null && $query->to !== null) {
            $range = DashboardDateRange::forDates($query->from, $query->to);
            $where .= ' AND ' . $config['date_column'] . '>=? AND ' . $config['date_column'] . '<?';
            $params[] = $range['start'];
            $params[] = $range['end'];
        }

        if (isset($query->filters['status']) && $query->filters['status'] !== '') {
            $where .= ' AND status=?';
            $params[] = (string) $query->filters['status'];
        }

        $total = (int) Database::scalar('SELECT COUNT(*) FROM ' . $config['table'] . ' WHERE ' . $where, $params);
        $sortColumns = ['created_at' => $config['date_column'], 'id' => 'id', 'status' => 'status'];
        if ($query->sort !== null && !array_key_exists($query->sort, $sortColumns)) {
            throw new \InvalidArgumentException('Unsupported sort field for this provider.');
        }
        $sort = $query->sort === null ? $config['date_column'] : $sortColumns[$query->sort];
        $direction = $query->direction;
        $limit = $query->perPage;
        $offset = $query->offset();

        $workflowProjection = match ($product) {
            'cafe-management' => ',(SELECT kt.id FROM hospitality_kitchen_tickets kt WHERE kt.tenant_id=' . $config['table'] . '.tenant_id AND kt.product_id=' . $config['table'] . '.saas_product_id AND kt.branch_id=' . $config['table'] . '.branch_id AND kt.order_id=' . $config['table'] . '.id LIMIT 1) AS kitchen_ticket_id'
                . ',(SELECT kt.status FROM hospitality_kitchen_tickets kt WHERE kt.tenant_id=' . $config['table'] . '.tenant_id AND kt.product_id=' . $config['table'] . '.saas_product_id AND kt.branch_id=' . $config['table'] . '.branch_id AND kt.order_id=' . $config['table'] . '.id LIMIT 1) AS kitchen_ticket_status'
                . ',EXISTS(SELECT 1 FROM hospitality_kitchen_tickets kt WHERE kt.tenant_id=' . $config['table'] . '.tenant_id AND kt.product_id=' . $config['table'] . '.saas_product_id AND kt.branch_id=' . $config['table'] . '.branch_id AND kt.order_id=' . $config['table'] . '.id) AS has_kitchen_ticket',
            'education-management' => ',full_name,phone,email',
            'apparel-management' => ',product_name,sku,size_label,color_label,unit_price',
            'pet-shop-management' => ',sku,item_name,category,species,unit_price',
            'bakery-management' => ',customer_name,contact_phone,product_name,quantity,delivery_at,price,design_notes',
            'florist-management' => ',customer_name,contact_phone,occasion,delivery_at,message,price',
            'laundry-management' => ',customer_name,contact_phone,item_count,service_type,due_at,total_price',
            'travel-agency-management' => ',departure_at,arrival_at,capacity'
                . ',(SELECT t.title FROM travel_trips t WHERE t.id=travel_departures.trip_id AND t.tenant_id=travel_departures.tenant_id AND t.product_id=travel_departures.product_id AND t.branch_id=travel_departures.branch_id) AS trip_title'
                . ',(SELECT COALESCE(SUM(br.capacity_units),0) FROM booking_resources br JOIN bookings b ON b.id=br.booking_id WHERE br.resource_id=travel_departures.resource_id AND br.tenant_id=travel_departures.tenant_id AND br.product_id=travel_departures.product_id AND b.status IN (\'pending\',\'confirmed\')) AS allocated_capacity',
            default => '',
        };
        $rows = Database::all(
            'SELECT id,' . $config['code_expression'] . ' AS code,status,' . $config['date_column'] . ' AS created_at' . $workflowProjection . '
             FROM ' . $config['table'] . ' WHERE ' . $where . '
             ORDER BY ' . $sort . ' ' . $direction . ',id DESC LIMIT ' . $limit . ' OFFSET ' . $offset,
            $params
        );

        return DashboardDataResult::ready($rows, [
            'page' => $query->page,
            'per_page' => $limit,
            'total' => $total,
            'total_pages' => (int) ceil($total / $limit),
            'from' => $range['start'] ?? null,
            'to_exclusive' => $range['end'] ?? null,
            'timezone' => DashboardDateRange::TIMEZONE,
            'unit' => $config['unit'],
            'branch_id' => $context->branchId,
        ]);
    }

    private function productSlugForContext(TenantContext $context): string
    {
        $slug = Database::scalar(
            'SELECT slug FROM saas_products WHERE id=? AND status<>?',
            [$context->productId, 'disabled']
        );
        return is_string($slug) ? $slug : '';
    }

    /** @return list<string> */
    public static function supportedProducts(): array
    {
        return array_keys(self::CONFIG);
    }
}
