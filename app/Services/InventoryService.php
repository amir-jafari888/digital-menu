<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\TenantContext;

final class InventoryService
{
    private const UNITS = ['unit', 'piece', 'kg', 'g', 'liter', 'ml', 'pack', 'box', 'meter'];

    public function items(TenantContext $context): array
    {
        $this->authorize($context, 'inventory.view');

        return Database::all(
            'SELECT id,sku,name,unit,quantity_on_hand,reorder_level,unit_cost,is_active,created_at,updated_at
             FROM inventory_items
             WHERE tenant_id=? AND product_id=? AND branch_id=? AND is_active=1
             ORDER BY name,id',
            [$context->tenantId, $context->productId, $context->branchId]
        );
    }

    public function createItem(TenantContext $context, array $input): int
    {
        $this->authorize($context, 'inventory.manage');
        $sku = strtoupper(trim((string) ($input['sku'] ?? '')));
        $name = trim((string) ($input['name'] ?? ''));
        $unit = trim((string) ($input['unit'] ?? 'unit'));
        $reorder = $this->decimal($input['reorder_level'] ?? 0, 3, false);
        $cost = $this->decimal($input['unit_cost'] ?? 0, 2, false);

        if (!preg_match('/^[A-Z0-9][A-Z0-9._-]{1,79}$/', $sku)) {
            throw new \InvalidArgumentException('Inventory SKU must be 2-80 safe characters.');
        }
        if ($name === '' || mb_strlen($name) > 160) {
            throw new \InvalidArgumentException('Inventory item name is required and must be at most 160 characters.');
        }
        if (!in_array($unit, self::UNITS, true)) {
            throw new \InvalidArgumentException('Unsupported inventory unit.');
        }
        if ((float) $reorder < 0 || (float) $cost < 0) {
            throw new \InvalidArgumentException('Inventory thresholds and costs cannot be negative.');
        }

        $warehouseId = Database::scalar(
            "SELECT id FROM inventory_warehouses WHERE tenant_id=? AND product_id=? AND branch_id=? AND code='default' AND is_active=1",
            [$context->tenantId,$context->productId,$context->branchId]
        );
        if (!$warehouseId) {
            $warehouseId = Database::insert(
                "INSERT INTO inventory_warehouses(tenant_id,product_id,branch_id,code,name,is_default,created_by)
                 VALUES(?,?,?,'default','انبار اصلی',1,?)",
                [$context->tenantId,$context->productId,$context->branchId,$context->userId]
            );
        }

        return Database::insert(
            'INSERT INTO inventory_items
                (tenant_id,product_id,branch_id,warehouse_id,sku,name,unit,reorder_level,unit_cost,created_by)
             VALUES(?,?,?,?,?,?,?,?,?,?)',
            [$context->tenantId,$context->productId,$context->branchId,(int)$warehouseId,$sku,$name,$unit,$reorder,$cost,$context->userId]
        );
    }

    public function moveStock(TenantContext $context, int $itemId, string $type, mixed $quantity, mixed $unitCost = null, string $note = '', ?string $referenceType = null, ?int $referenceId = null): array
    {
        $this->authorize($context, 'inventory.manage');
        if (!in_array($type, ['purchase','sale','consumption','return','adjustment'], true)) {
            throw new \InvalidArgumentException('Unsupported inventory movement type.');
        }
        $amount = $this->decimal($quantity, 3, true);
        if ((float) $amount === 0.0) {
            throw new \InvalidArgumentException('Movement quantity cannot be zero.');
        }
        if ($type !== 'adjustment' && (float) $amount < 0) {
            throw new \InvalidArgumentException('Only an adjustment can use a negative quantity.');
        }
        $delta = match ($type) {
            'purchase', 'return' => $amount,
            'sale', 'consumption' => '-' . ltrim($amount, '+'),
            'adjustment' => $amount,
        };
        if (str_starts_with($delta, '--')) {
            $delta = substr($delta, 1);
        }
        $cost = $unitCost === null ? null : $this->decimal($unitCost, 2, false);
        if ($cost !== null && (float) $cost < 0) {
            throw new \InvalidArgumentException('Unit cost cannot be negative.');
        }
        $note = mb_substr(trim($note), 0, 255);
        if ($referenceType !== null && !preg_match('/^[a-z][a-z0-9._-]{1,39}$/', $referenceType)) {
            throw new \InvalidArgumentException('Invalid inventory reference type.');
        }
        if ($referenceId !== null && $referenceId < 1) {
            throw new \InvalidArgumentException('Invalid inventory reference identifier.');
        }

        $pdo = Database::pdo();
        $pdo->beginTransaction();
        try {
            $item = Database::one(
                'SELECT id,quantity_on_hand,reserved_quantity,unit_cost FROM inventory_items
                 WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND is_active=1
                 FOR UPDATE',
                [$itemId,$context->tenantId,$context->productId,$context->branchId]
            );
            if (!$item) {
                throw new \DomainException('Inventory item not found in the selected tenant, product and branch.');
            }
            $next = round((float) $item['quantity_on_hand'] + (float) $delta, 3);
            if ($next < 0) {
                throw new \DomainException('Insufficient stock; negative inventory is not allowed.');
            }
            $effectiveCost = $cost ?? (string) $item['unit_cost'];
            Database::run(
                'INSERT INTO inventory_movements
                    (tenant_id,product_id,branch_id,item_id,movement_type,quantity_delta,unit_cost,reference_type,reference_id,note,actor_user_id)
                 VALUES(?,?,?,?,?,?,?,?,?,?,?)',
                [$context->tenantId,$context->productId,$context->branchId,$itemId,$type,$delta,$effectiveCost,$referenceType,$referenceId,$note,$context->userId]
            );
            Database::run(
                'UPDATE inventory_items SET quantity_on_hand=?,unit_cost=? WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',
                [number_format($next,3,'.',''),$effectiveCost,$itemId,$context->tenantId,$context->productId,$context->branchId]
            );
            Database::run(
                "INSERT INTO audit_events(tenant_id,actor_user_id,event_key,subject_type,subject_id,payload_json)
                 VALUES(?,?,'inventory.stock.moved','inventory_item',?,?)",
                [$context->tenantId,$context->userId,$itemId,json_encode(['product_id'=>$context->productId,'branch_id'=>$context->branchId,'type'=>$type,'delta'=>$delta,'balance'=>$next],JSON_THROW_ON_ERROR)]
            );
            $pdo->commit();

            return ['item_id'=>$itemId,'quantity_on_hand'=>number_format($next,3,'.',''),'movement_type'=>$type];
        } catch (\Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
    }

    public function movements(TenantContext $context, int $itemId, int $limit = 50): array
    {
        $this->authorize($context, 'inventory.view');
        if ($itemId < 1) {
            throw new \InvalidArgumentException('Invalid inventory item.');
        }
        $limit = max(1, min(100, $limit));

        return Database::all(
            'SELECT id,movement_type,quantity_delta,unit_cost,reference_type,reference_id,note,actor_user_id,created_at
             FROM inventory_movements
             WHERE item_id=? AND tenant_id=? AND product_id=? AND branch_id=?
             ORDER BY id DESC LIMIT ' . $limit,
            [$itemId,$context->tenantId,$context->productId,$context->branchId]
        );
    }

    private function authorize(TenantContext $context, string $permission): void
    {
        (new ModuleAccessService())->requirePermission($context, 'inventory-ledger', $permission);
    }

    private function decimal(mixed $value, int $scale, bool $allowNegative): string
    {
        if (!is_scalar($value) || !preg_match('/^-?\d{1,11}(?:\.\d{1,' . $scale . '})?$/', trim((string) $value))) {
            throw new \InvalidArgumentException('Invalid decimal quantity or amount.');
        }
        $number = (float) $value;
        if (!$allowNegative && $number < 0) {
            throw new \InvalidArgumentException('Negative values are not allowed.');
        }

        return number_format($number, $scale, '.', '');
    }
}
