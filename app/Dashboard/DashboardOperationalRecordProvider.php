<?php
declare(strict_types=1);

namespace App\Dashboard;

use App\Core\Database;
use App\Core\TenantContext;

/** Specialized safe record readers for the restaurant and salon pilot products. */
final class DashboardOperationalRecordProvider implements DashboardDataProviderInterface
{
    private const CONFIG = [
        'restaurant-management' => [
            'table' => 'orders', 'product_column' => 'saas_product_id', 'date_column' => 'placed_at',
            'select' => 'id,code,status,placed_at AS created_at,(SELECT kt.id FROM hospitality_kitchen_tickets kt WHERE kt.tenant_id=orders.tenant_id AND kt.product_id=orders.saas_product_id AND kt.branch_id=orders.branch_id AND kt.order_id=orders.id LIMIT 1) AS kitchen_ticket_id,(SELECT kt.status FROM hospitality_kitchen_tickets kt WHERE kt.tenant_id=orders.tenant_id AND kt.product_id=orders.saas_product_id AND kt.branch_id=orders.branch_id AND kt.order_id=orders.id LIMIT 1) AS kitchen_ticket_status,EXISTS(SELECT 1 FROM hospitality_kitchen_tickets kt WHERE kt.tenant_id=orders.tenant_id AND kt.product_id=orders.saas_product_id AND kt.branch_id=orders.branch_id AND kt.order_id=orders.id) AS has_kitchen_ticket', 'unit' => 'سفارش',
            'sorts' => ['created_at' => 'placed_at', 'id' => 'id', 'status' => 'status'],
        ],
        'salon-management' => [
            'table' => 'salon_appointments', 'product_column' => 'product_id', 'date_column' => 'starts_at',
            'select' => 'id,status,starts_at AS created_at,ends_at', 'unit' => 'نوبت',
            'sorts' => ['created_at' => 'starts_at', 'id' => 'id', 'status' => 'status'],
        ],
    ];

    public function supports(string $product): bool
    {
        return isset(self::CONFIG[$product]);
    }

    public function fetch(string $product, TenantContext $context, DashboardDataQuery $query): DashboardDataResult
    {
        $config = self::CONFIG[$product] ?? null;
        if ($config === null) {
            return DashboardDataResult::unavailable('No specialized record provider is registered for this product.');
        }
        if ($context->tenantId < 1 || $context->productId < 1) {
            throw new \DomainException('A tenant and product context are required.');
        }
        if ($context->branchId < 1) {
            return DashboardDataResult::unavailable('Select an accessible branch to view its dashboard data.');
        }
        $actualProduct = Database::scalar('SELECT slug FROM saas_products WHERE id=? AND status<>?', [$context->productId, 'disabled']);
        if ($actualProduct !== $product) {
            throw new \DomainException('Requested dashboard product does not match the authorized product context.');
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

        $sorts = $config['sorts'];
        if ($query->sort !== null && !isset($sorts[$query->sort])) {
            throw new \InvalidArgumentException('Unsupported sort field for this provider.');
        }
        $sort = $query->sort === null ? $config['date_column'] : $sorts[$query->sort];
        $total = (int) Database::scalar('SELECT COUNT(*) FROM ' . $config['table'] . ' WHERE ' . $where, $params);
        $rows = Database::all(
            'SELECT ' . $config['select'] . ' FROM ' . $config['table'] . ' WHERE ' . $where
            . ' ORDER BY ' . $sort . ' ' . $query->direction . ',id DESC LIMIT ' . $query->perPage . ' OFFSET ' . $query->offset(),
            $params
        );

        return DashboardDataResult::ready($rows, [
            'page' => $query->page,
            'per_page' => $query->perPage,
            'total' => $total,
            'total_pages' => (int) ceil($total / $query->perPage),
            'from' => $range['start'] ?? null,
            'to_exclusive' => $range['end'] ?? null,
            'timezone' => DashboardDateRange::TIMEZONE,
            'unit' => $config['unit'],
            'branch_id' => $context->branchId,
        ]);
    }
}
