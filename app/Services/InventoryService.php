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

        $pdo=Database::pdo();
        $ownsTransaction=!$pdo->inTransaction();
        if($ownsTransaction)$pdo->beginTransaction();
        try {
            (new QuotaService())->assertCanCreate($context,'inventory_items');
            $requestedWarehouseId=(int)($input['warehouse_id']??0);
            if($requestedWarehouseId>0){
                $warehouseId=Database::scalar('SELECT id FROM inventory_warehouses WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND is_active=1',[$requestedWarehouseId,$context->tenantId,$context->productId,$context->branchId]);
                if(!$warehouseId)throw new \DomainException('Warehouse not found in current scope.');
            }else{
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
            }
    
            $itemId=Database::insert(
                'INSERT INTO inventory_items
                    (tenant_id,product_id,branch_id,warehouse_id,sku,name,unit,reorder_level,unit_cost,created_by)
                 VALUES(?,?,?,?,?,?,?,?,?,?)',
                [$context->tenantId,$context->productId,$context->branchId,(int)$warehouseId,$sku,$name,$unit,$reorder,$cost,$context->userId]
            );
            if($ownsTransaction)$pdo->commit();
            return $itemId;
        } catch (\Throwable $error) {
            if($ownsTransaction&&$pdo->inTransaction())$pdo->rollBack();
            throw $error;
        }
    }

    public function moveStock(TenantContext $context, int $itemId, string $type, mixed $quantity, mixed $unitCost = null, string $note = '', ?string $referenceType = null, ?int $referenceId = null, ?string $idempotencyKey = null, ?string $inputUnit = null): array
    {
        $this->authorize($context, 'inventory.manage');
        if (!in_array($type, ['purchase','sale','consumption','return','adjustment','waste','purchase_return','production'], true)) {
            throw new \InvalidArgumentException('Unsupported inventory movement type.');
        }
        $amount = $this->decimal($quantity, 3, true);
        if ((float) $amount === 0.0) {
            throw new \InvalidArgumentException('Movement quantity cannot be zero.');
        }
        if ($type !== 'adjustment' && (float) $amount < 0) {
            throw new \InvalidArgumentException('Only an adjustment can use a negative quantity.');
        }
        $cost = $unitCost === null ? null : $this->decimal($unitCost, 2, false);
        if ($cost !== null && (float) $cost < 0) {
            throw new \InvalidArgumentException('Unit cost cannot be negative.');
        }
        $note = mb_substr(trim($note), 0, 255);
        if ($idempotencyKey !== null && !preg_match('/^[A-Za-z0-9._:-]{8,100}$/', $idempotencyKey)) {
            throw new \InvalidArgumentException('Invalid stock movement idempotency key.');
        }
        if ($referenceType !== null && !preg_match('/^[a-z][a-z0-9._-]{1,39}$/', $referenceType)) {
            throw new \InvalidArgumentException('Invalid inventory reference type.');
        }
        if ($referenceId !== null && $referenceId < 1) {
            throw new \InvalidArgumentException('Invalid inventory reference identifier.');
        }

        $pdo = Database::pdo();
        $ownsTransaction = !$pdo->inTransaction();
        if ($ownsTransaction) $pdo->beginTransaction();
        try {
            $item = Database::one(
                'SELECT id,unit,quantity_on_hand,reserved_quantity,unit_cost FROM inventory_items
                 WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND is_active=1
                 FOR UPDATE',
                [$itemId,$context->tenantId,$context->productId,$context->branchId]
            );
            if (!$item) {
                throw new \DomainException('Inventory item not found in the selected tenant, product and branch.');
            }
            $baseUnit = (string)$item['unit'];
            $requestedUnit = trim($inputUnit ?? $baseUnit);
            if ($requestedUnit === '') {
                throw new \InvalidArgumentException('Inventory movement unit is required.');
            }
            if ($requestedUnit !== $baseUnit) {
                $factor = Database::scalar(
                    'SELECT factor FROM inventory_unit_conversions
                     WHERE item_id=? AND tenant_id=? AND product_id=? AND from_unit=? AND to_unit=?',
                    [$itemId,$context->tenantId,$context->productId,$requestedUnit,$baseUnit]
                );
                if ($factor === null) {
                    $reverse = Database::scalar(
                        'SELECT factor FROM inventory_unit_conversions
                         WHERE item_id=? AND tenant_id=? AND product_id=? AND from_unit=? AND to_unit=?',
                        [$itemId,$context->tenantId,$context->productId,$baseUnit,$requestedUnit]
                    );
                    if ($reverse === null || (float)$reverse <= 0) {
                        throw new \InvalidArgumentException('No conversion exists between the requested unit and inventory base unit.');
                    }
                    $factor = 1 / (float)$reverse;
                }
                $amount = number_format((float)$amount * (float)$factor, 3, '.', '');
            }
            $delta = match ($type) {
                'purchase', 'return', 'production' => $amount,
                'sale', 'consumption', 'waste', 'purchase_return' => '-' . ltrim($amount, '+'),
                'adjustment' => $amount,
            };
            if (str_starts_with($delta, '--')) {
                $delta = substr($delta, 1);
            }
            $payloadHash = hash('sha256', json_encode([$itemId,$type,$amount,$inputUnit ?? $baseUnit,$cost,$referenceType,$referenceId,$note], JSON_THROW_ON_ERROR));
            if ($idempotencyKey !== null) {
                $existing = Database::one('SELECT payload_hash,movement_id FROM inventory_operation_keys WHERE tenant_id=? AND product_id=? AND branch_id=? AND idempotency_key=? FOR UPDATE',[$context->tenantId,$context->productId,$context->branchId,$idempotencyKey]);
                if ($existing) {
                    if (!hash_equals((string)$existing['payload_hash'],$payloadHash)) throw new \DomainException('Stock movement idempotency key was reused with different content.');
                    $current = (string)Database::scalar('SELECT quantity_on_hand FROM inventory_items WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$itemId,$context->tenantId,$context->productId,$context->branchId]);
                    $this->syncIndustryStockProjection($context,$itemId,$current);
                    if ($ownsTransaction) $pdo->commit();
                    return ['item_id'=>$itemId,'quantity_on_hand'=>$current,'movement_type'=>$type,'idempotent_replay'=>true];
                }
            }
            $next = round((float) $item['quantity_on_hand'] + (float) $delta, 3);
            if ($next < (float)$item['reserved_quantity']) {
                throw new \DomainException('Movement would consume stock reserved by another operation.');
            }
            $effectiveCost = $cost ?? (string) $item['unit_cost'];
            $movementId = Database::insert(
                'INSERT INTO inventory_movements
                    (tenant_id,product_id,branch_id,item_id,movement_type,quantity_delta,unit_cost,reference_type,reference_id,note,actor_user_id)
                 VALUES(?,?,?,?,?,?,?,?,?,?,?)',
                [$context->tenantId,$context->productId,$context->branchId,$itemId,$type,$delta,$effectiveCost,$referenceType,$referenceId,$note,$context->userId]
            );
            Database::run(
                'UPDATE inventory_items SET quantity_on_hand=?,unit_cost=? WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',
                [number_format($next,3,'.',''),$effectiveCost,$itemId,$context->tenantId,$context->productId,$context->branchId]
            );
            $this->syncIndustryStockProjection($context,$itemId,number_format($next,3,'.',''));
            if ($idempotencyKey !== null) {
                Database::run('INSERT INTO inventory_operation_keys(tenant_id,product_id,branch_id,idempotency_key,payload_hash,movement_id) VALUES(?,?,?,?,?,?)',[$context->tenantId,$context->productId,$context->branchId,$idempotencyKey,$payloadHash,$movementId]);
            }
            Database::run(
                "INSERT INTO audit_events(tenant_id,actor_user_id,event_key,subject_type,subject_id,payload_json)
                 VALUES(?,?,'inventory.stock.moved','inventory_item',?,?)",
                [$context->tenantId,$context->userId,$itemId,json_encode(['product_id'=>$context->productId,'branch_id'=>$context->branchId,'type'=>$type,'delta'=>$delta,'balance'=>$next],JSON_THROW_ON_ERROR)]
            );
            if ($ownsTransaction) $pdo->commit();

            return ['item_id'=>$itemId,'quantity_on_hand'=>number_format($next,3,'.',''),'movement_type'=>$type,'movement_id'=>$movementId,'idempotent_replay'=>false];
        } catch (\Throwable $error) {
            if ($ownsTransaction && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $error;
        }
    }

    public function reconcileItem(TenantContext $context,int $itemId): array
    {
        $this->authorize($context,'inventory.view');
        $item=Database::one('SELECT id,quantity_on_hand,reserved_quantity FROM inventory_items WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$itemId,$context->tenantId,$context->productId,$context->branchId]);
        if(!$item)throw new \DomainException('Inventory item not found in the selected scope.');
        $ledger=(float)Database::scalar('SELECT COALESCE(SUM(quantity_delta),0) FROM inventory_movements WHERE item_id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$itemId,$context->tenantId,$context->productId,$context->branchId]);
        $balance=(float)$item['quantity_on_hand'];
        return ['item_id'=>$itemId,'ledger_balance'=>number_format($ledger,3,'.',''),'cached_balance'=>number_format($balance,3,'.',''),'difference'=>number_format($balance-$ledger,3,'.',''),'reserved_quantity'=>(string)$item['reserved_quantity'],'balanced'=>abs($balance-$ledger)<0.001];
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


    public function refreshIndustryProjection(TenantContext $context,int $itemId,string $quantity): void
    {
        $this->authorize($context,'inventory.manage');
        if(!preg_match('/^\d{1,11}(?:\.\d{1,3})?$/',$quantity))throw new \InvalidArgumentException('Invalid stock projection quantity.');
        $this->syncIndustryStockProjection($context,$itemId,number_format((float)$quantity,3,'.',''));
    }

    private function syncIndustryStockProjection(TenantContext $context,int $itemId,string $quantity): void
    {
        $link=Database::one('SELECT industry_slug,record_id FROM industry_inventory_links WHERE tenant_id=? AND product_id=? AND branch_id=? AND inventory_item_id=?',[$context->tenantId,$context->productId,$context->branchId,$itemId]);
        if(!$link)return;
        $table=match((string)$link['industry_slug']){'apparel'=>'apparel_variants','pet-shop'=>'petshop_catalog_items',default=>null};
        if($table===null)return;
        Database::run('UPDATE '.$table.' SET stock_qty=? WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$quantity,(int)$link['record_id'],$context->tenantId,$context->productId,$context->branchId]);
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
