<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\TenantContext;
use DomainException;
use Throwable;

/**
 * Inventory-backed order/return lifecycle for apparel variants and pet-shop items.
 * This is deliberately not a payment or accounting ledger.
 */
final class IndustryCommerceOrderService
{
    private const INDUSTRIES = [
        'apparel' => ['module'=>'apparel-operations','table'=>'apparel_variants','name_column'=>'product_name'],
        'pet-shop' => ['module'=>'pet-shop-operations','table'=>'petshop_catalog_items','name_column'=>'item_name'],
    ];

    public function createOrder(TenantContext $context,string $code,string $idempotencyKey,array $lines): array
    {
        $definition=$this->definition($context);
        $this->authorize($context,$definition,'manage');
        (new ModuleAccessService())->requirePermission($context,'inventory-ledger','inventory.manage');
        $code=strtoupper(trim($code));$idempotencyKey=trim($idempotencyKey);
        if(!preg_match('/^[A-Z0-9][A-Z0-9._-]{1,59}$/',$code)||!preg_match('/^[A-Za-z0-9._:-]{8,100}$/',$idempotencyKey)||!is_array($lines)||$lines===[]||count($lines)>50) {
            throw new \InvalidArgumentException('A valid order code, idempotency key and 1-50 order lines are required.');
        }
        $normalized=[];
        foreach($lines as $line) {
            if(!is_array($line)||!is_scalar($line['record_id']??null)||!is_scalar($line['quantity']??null))throw new \InvalidArgumentException('Invalid commerce order line.');
            $recordId=(int)$line['record_id'];$quantity=trim((string)$line['quantity']);
            if($recordId<1||!preg_match('/^\d{1,9}(?:\.\d{1,3})?$/',$quantity)||(float)$quantity<=0)throw new \InvalidArgumentException('Each order line requires a valid catalog record and positive quantity.');
            $normalized[$recordId]=($normalized[$recordId]??0.0)+(float)$quantity;
        }
        ksort($normalized,SORT_NUMERIC);
        $payloadHash=hash('sha256',json_encode(['code'=>$code,'lines'=>$normalized],JSON_THROW_ON_ERROR));
        $pdo=Database::pdo();$pdo->beginTransaction();
        try {
            $existing=Database::one('SELECT id,payload_hash FROM industry_commerce_orders WHERE tenant_id=? AND product_id=? AND branch_id=? AND industry_slug=? AND idempotency_key=? FOR UPDATE',[$context->tenantId,$context->productId,$context->branchId,$definition['industry'],$idempotencyKey]);
            if($existing) {
                if(!hash_equals((string)$existing['payload_hash'],$payloadHash))throw new DomainException('Commerce order idempotency key was reused with a different payload.');
                $orderId=(int)$existing['id'];$pdo->commit();return ['order'=>$this->detail($context,$orderId),'idempotent_replay'=>true];
            }
            $prepared=[];$warehouseId=null;
            foreach($normalized as $recordId=>$quantity) {
                $record=Database::one('SELECT id,'.$definition['name_column'].' AS item_name,sku,unit_price,status FROM '.$definition['table'].' WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? FOR UPDATE',[$recordId,$context->tenantId,$context->productId,$context->branchId]);
                if(!$record||(string)$record['status']!=='active')throw new DomainException('Commerce order item is missing, inactive or outside the selected scope.');
                $link=Database::one('SELECT l.inventory_item_id,i.sku,i.name,i.warehouse_id,i.quantity_on_hand,i.reserved_quantity FROM industry_inventory_links l JOIN inventory_items i ON i.id=l.inventory_item_id AND i.tenant_id=l.tenant_id AND i.product_id=l.product_id AND i.branch_id=l.branch_id WHERE l.tenant_id=? AND l.product_id=? AND l.branch_id=? AND l.industry_slug=? AND l.record_id=? AND i.is_active=1 FOR UPDATE',[$context->tenantId,$context->productId,$context->branchId,$definition['industry'],$recordId]);
                if(!$link)throw new DomainException('Every sellable apparel/pet-shop item must be linked to an active Inventory Ledger item.');
                if(strtoupper((string)$record['sku'])!==strtoupper((string)$link['sku']))throw new DomainException('Catalog SKU and linked Inventory SKU do not match.');
                if((float)$record['unit_price']<0)throw new DomainException('Catalog price snapshot is invalid.');
                $lineWarehouse=(int)$link['warehouse_id'];
                if($lineWarehouse<1)throw new DomainException('Commerce item must belong to an active inventory warehouse.');
                if($warehouseId===null)$warehouseId=$lineWarehouse;
                elseif($warehouseId!==$lineWarehouse)throw new DomainException('A commerce order must use one warehouse; split lines by warehouse.');
                $prepared[]=['record_id'=>(int)$recordId,'quantity'=>$quantity,'record'=>$record,'link'=>$link];
            }
            if($warehouseId===null)throw new DomainException('Commerce order has no inventory warehouse.');
            $orderId=Database::insert("INSERT INTO industry_commerce_orders(tenant_id,product_id,branch_id,warehouse_id,industry_slug,code,status,idempotency_key,payload_hash,created_by) VALUES(?,?,?,?,?,?,'draft',?,?,?)",[$context->tenantId,$context->productId,$context->branchId,$warehouseId,$definition['industry'],$code,$idempotencyKey,$payloadHash,$context->userId]);
            foreach($prepared as $line) {
                $record=$line['record'];$link=$line['link'];
                Database::run('INSERT INTO industry_commerce_order_lines(order_id,tenant_id,product_id,branch_id,record_id,inventory_item_id,sku_snapshot,item_name_snapshot,unit_price_snapshot,quantity) VALUES(?,?,?,?,?,?,?,?,?,?)',[$orderId,$context->tenantId,$context->productId,$context->branchId,$line['record_id'],(int)$link['inventory_item_id'],(string)$record['sku'],(string)$record['item_name'],(int)$record['unit_price'],number_format((float)$line['quantity'],3,'.','')]);
            }
            Database::run('INSERT INTO audit_events(tenant_id,actor_user_id,event_key,subject_type,subject_id,payload_json) VALUES(?,?,?,?,?,?)',[$context->tenantId,$context->userId,'industry.commerce.order.created','industry_commerce_order',$orderId,json_encode(['product_id'=>$context->productId,'branch_id'=>$context->branchId,'industry'=>$definition['industry'],'line_count'=>count($normalized)],JSON_THROW_ON_ERROR)]);
            $pdo->commit();
            return ['order'=>$this->detail($context,$orderId),'idempotent_replay'=>false];
        } catch(Throwable $error) {
            if($pdo->inTransaction())$pdo->rollBack();
            throw $error;
        }
    }

    public function transition(TenantContext $context,int $orderId,string $nextStatus): array
    {
        $definition=$this->definition($context);
        $this->authorize($context,$definition,'manage');
        (new ModuleAccessService())->requirePermission($context,'inventory-ledger','inventory.manage');
        if(!in_array($nextStatus,['confirmed','fulfilled','canceled'],true))throw new \InvalidArgumentException('Unsupported commerce order command.');
        $pdo=Database::pdo();
        $order=Database::one('SELECT id,status,warehouse_id,reservation_id FROM industry_commerce_orders WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND industry_slug=?',[$orderId,$context->tenantId,$context->productId,$context->branchId,$definition['industry']]);
        if(!$order)throw new DomainException('Commerce order not found in the selected scope.');
        $current=(string)$order['status'];
        if($current===$nextStatus)return $this->detail($context,$orderId);

        if($nextStatus==='confirmed') {
            if(!in_array($current,['draft','reserving'],true))throw new DomainException('Commerce order transition is not allowed.');
            if($current==='draft') {
                $pdo->beginTransaction();
                try {
                    $locked=Database::one('SELECT status FROM industry_commerce_orders WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? FOR UPDATE',[$orderId,$context->tenantId,$context->productId,$context->branchId]);
                    if(!$locked)throw new DomainException('Commerce order not found in the selected scope.');
                    if((string)$locked['status']==='draft')Database::run("UPDATE industry_commerce_orders SET status='reserving',updated_at=NOW() WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?",[$orderId,$context->tenantId,$context->productId,$context->branchId]);
                    elseif((string)$locked['status']!=='reserving')throw new DomainException('Commerce order changed while it was being confirmed.');
                    $pdo->commit();
                } catch(Throwable $error) { if($pdo->inTransaction())$pdo->rollBack();throw $error; }
            }
            $order=Database::one('SELECT warehouse_id FROM industry_commerce_orders WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND industry_slug=?',[$orderId,$context->tenantId,$context->productId,$context->branchId,$definition['industry']]);
            $lines=Database::all('SELECT inventory_item_id,quantity FROM industry_commerce_order_lines WHERE order_id=? AND tenant_id=? AND product_id=? AND branch_id=? ORDER BY inventory_item_id',[$orderId,$context->tenantId,$context->productId,$context->branchId]);
            if(!$lines)throw new DomainException('Commerce order has no lines.');
            $reservationLines=array_map(static fn(array $line):array=>['item_id'=>(int)$line['inventory_item_id'],'quantity'=>(string)$line['quantity']],$lines);
            try {
                $reservationId=(new InventoryEngineService())->reserve($context,(int)$order['warehouse_id'],'industry_sale',$orderId,'commerce-reserve:'.$orderId,$reservationLines,null,'Commerce order #'.$orderId);
            } catch(Throwable $error) {
                $pdo->beginTransaction();
                try { Database::run("UPDATE industry_commerce_orders SET status='draft',updated_at=NOW() WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND status='reserving'",[$orderId,$context->tenantId,$context->productId,$context->branchId]);$pdo->commit(); }
                catch(Throwable $rollbackError) { if($pdo->inTransaction())$pdo->rollBack(); }
                throw $error;
            }
            // If finalization fails after reservation succeeds, retain the reserving state.
            // A retry reuses the same reservation idempotency key and completes the order.
            $pdo->beginTransaction();
            try {
                $locked=Database::one('SELECT status FROM industry_commerce_orders WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? FOR UPDATE',[$orderId,$context->tenantId,$context->productId,$context->branchId]);
                if(!$locked||!in_array((string)$locked['status'],['reserving','confirmed'],true))throw new DomainException('Commerce order changed while stock was being reserved.');
                Database::run("UPDATE industry_commerce_orders SET reservation_id=?,status='confirmed',updated_at=NOW() WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?",[$reservationId,$orderId,$context->tenantId,$context->productId,$context->branchId]);
                Database::run('INSERT INTO audit_events(tenant_id,actor_user_id,event_key,subject_type,subject_id,payload_json) VALUES(?,?,?,?,?,?)',[$context->tenantId,$context->userId,'industry.commerce.order.confirmed','industry_commerce_order',$orderId,json_encode(['product_id'=>$context->productId,'branch_id'=>$context->branchId,'reservation_id'=>$reservationId],JSON_THROW_ON_ERROR)]);
                $pdo->commit();
            } catch(Throwable $error) { if($pdo->inTransaction())$pdo->rollBack();throw $error; }
            return $this->detail($context,$orderId);
        }

        if($nextStatus==='fulfilled') {
            if(!in_array($current,['confirmed','fulfilling'],true))throw new DomainException('Only confirmed commerce orders can be fulfilled.');
            $pdo->beginTransaction();
            try {
                $locked=Database::one('SELECT status,reservation_id FROM industry_commerce_orders WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? FOR UPDATE',[$orderId,$context->tenantId,$context->productId,$context->branchId]);
                if(!$locked)throw new DomainException('Commerce order not found in the selected scope.');
                if((string)$locked['status']==='confirmed')Database::run("UPDATE industry_commerce_orders SET status='fulfilling',updated_at=NOW() WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?",[$orderId,$context->tenantId,$context->productId,$context->branchId]);
                elseif((string)$locked['status']!=='fulfilling')throw new DomainException('Commerce order changed while it was being fulfilled.');
                $reservationId=(int)($locked['reservation_id']??0);
                $pdo->commit();
            } catch(Throwable $error) { if($pdo->inTransaction())$pdo->rollBack();throw $error; }
            if($reservationId<1)throw new DomainException('Confirmed commerce order has no stock reservation.');
            try {
                (new InventoryEngineService())->consumeReservation($context,$reservationId,'Fulfillment of commerce order #'.$orderId);
                foreach(Database::all('SELECT inventory_item_id FROM industry_commerce_order_lines WHERE order_id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$orderId,$context->tenantId,$context->productId,$context->branchId]) as $line) {
                    $balance=(string)Database::scalar('SELECT quantity_on_hand FROM inventory_items WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[(int)$line['inventory_item_id'],$context->tenantId,$context->productId,$context->branchId]);
                    (new InventoryService())->refreshIndustryProjection($context,(int)$line['inventory_item_id'],$balance);
                }
                $pdo->beginTransaction();
                Database::run("UPDATE industry_commerce_orders SET status='fulfilled',updated_at=NOW() WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND status='fulfilling'",[$orderId,$context->tenantId,$context->productId,$context->branchId]);
                Database::run('INSERT INTO audit_events(tenant_id,actor_user_id,event_key,subject_type,subject_id,payload_json) VALUES(?,?,?,?,?,?)',[$context->tenantId,$context->userId,'industry.commerce.order.fulfilled','industry_commerce_order',$orderId,json_encode(['product_id'=>$context->productId,'branch_id'=>$context->branchId,'reservation_id'=>$reservationId],JSON_THROW_ON_ERROR)]);
                $pdo->commit();
            } catch(Throwable $error) {
                if($pdo->inTransaction())$pdo->rollBack();
                $pdo->beginTransaction();
                try { Database::run("UPDATE industry_commerce_orders SET status='confirmed',updated_at=NOW() WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND status='fulfilling'",[$orderId,$context->tenantId,$context->productId,$context->branchId]);$pdo->commit(); }
                catch(Throwable $rollbackError) { if($pdo->inTransaction())$pdo->rollBack(); }
                throw $error;
            }
            return $this->detail($context,$orderId);
        }

        if($nextStatus==='canceled') {
            if(!in_array($current,['draft','confirmed','canceling'],true))throw new DomainException('Commerce order cannot be canceled in its current state.');
            if($current==='draft') {
                $pdo->beginTransaction();
                try {
                    $locked=Database::one('SELECT status FROM industry_commerce_orders WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? FOR UPDATE',[$orderId,$context->tenantId,$context->productId,$context->branchId]);
                    if(!$locked||(string)$locked['status']!=='draft')throw new DomainException('Commerce order changed while it was being canceled.');
                    Database::run("UPDATE industry_commerce_orders SET status='canceled',updated_at=NOW() WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?",[$orderId,$context->tenantId,$context->productId,$context->branchId]);
                    $pdo->commit();
                } catch(Throwable $error) { if($pdo->inTransaction())$pdo->rollBack();throw $error; }
            } else {
                $pdo->beginTransaction();
                try {
                    $locked=Database::one('SELECT status,reservation_id FROM industry_commerce_orders WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? FOR UPDATE',[$orderId,$context->tenantId,$context->productId,$context->branchId]);
                    if(!$locked)throw new DomainException('Commerce order not found in the selected scope.');
                    if((string)$locked['status']==='confirmed')Database::run("UPDATE industry_commerce_orders SET status='canceling',updated_at=NOW() WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?",[$orderId,$context->tenantId,$context->productId,$context->branchId]);
                    elseif((string)$locked['status']!=='canceling')throw new DomainException('Commerce order changed while it was being canceled.');
                    $reservationId=(int)($locked['reservation_id']??0);
                    $pdo->commit();
                } catch(Throwable $error) { if($pdo->inTransaction())$pdo->rollBack();throw $error; }
                try {
                    if($reservationId>0)(new InventoryEngineService())->releaseReservation($context,$reservationId,'Cancellation of commerce order #'.$orderId);
                    $pdo->beginTransaction();
                    Database::run("UPDATE industry_commerce_orders SET status='canceled',updated_at=NOW() WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND status='canceling'",[$orderId,$context->tenantId,$context->productId,$context->branchId]);
                    $pdo->commit();
                } catch(Throwable $error) {
                    if($pdo->inTransaction())$pdo->rollBack();
                    $pdo->beginTransaction();
                    try { Database::run("UPDATE industry_commerce_orders SET status='confirmed',updated_at=NOW() WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND status='canceling'",[$orderId,$context->tenantId,$context->productId,$context->branchId]);$pdo->commit(); }
                    catch(Throwable $rollbackError) { if($pdo->inTransaction())$pdo->rollBack(); }
                    throw $error;
                }
            }
            Database::run('INSERT INTO audit_events(tenant_id,actor_user_id,event_key,subject_type,subject_id,payload_json) VALUES(?,?,?,?,?,?)',[$context->tenantId,$context->userId,'industry.commerce.order.canceled','industry_commerce_order',$orderId,json_encode(['product_id'=>$context->productId,'branch_id'=>$context->branchId,'previous_status'=>$current],JSON_THROW_ON_ERROR)]);
            return $this->detail($context,$orderId);
        }
        throw new \InvalidArgumentException('Unsupported commerce order command.');
    }

    public function returnItems(TenantContext $context,int $orderId,string $code,string $idempotencyKey,array $lines): array
    {
        $definition=$this->definition($context);
        $this->authorize($context,$definition,'manage');
        (new ModuleAccessService())->requirePermission($context,'inventory-ledger','inventory.manage');
        $code=strtoupper(trim($code));$idempotencyKey=trim($idempotencyKey);
        if(!preg_match('/^[A-Z0-9][A-Z0-9._-]{1,59}$/',$code)||!preg_match('/^[A-Za-z0-9._:-]{8,100}$/',$idempotencyKey)||!is_array($lines)||$lines===[]||count($lines)>50)throw new \InvalidArgumentException('A valid return code, idempotency key and 1-50 return lines are required.');
        $normalized=[];
        foreach($lines as $line) {
            if(!is_array($line)||!is_scalar($line['order_line_id']??null)||!is_scalar($line['quantity']??null))throw new \InvalidArgumentException('Invalid commerce return line.');
            $lineId=(int)$line['order_line_id'];$quantity=trim((string)$line['quantity']);
            if($lineId<1||!preg_match('/^\d{1,9}(?:\.\d{1,3})?$/',$quantity)||(float)$quantity<=0)throw new \InvalidArgumentException('Each return line requires a valid order line and positive quantity.');
            $normalized[$lineId]=($normalized[$lineId]??0.0)+(float)$quantity;
        }
        ksort($normalized,SORT_NUMERIC);
        $payloadHash=hash('sha256',json_encode(['order_id'=>$orderId,'code'=>$code,'lines'=>$normalized],JSON_THROW_ON_ERROR));
        $pdo=Database::pdo();$pdo->beginTransaction();
        try {
            $existing=Database::one('SELECT id,payload_hash FROM industry_commerce_returns WHERE tenant_id=? AND product_id=? AND branch_id=? AND industry_slug=? AND idempotency_key=? FOR UPDATE',[$context->tenantId,$context->productId,$context->branchId,$definition['industry'],$idempotencyKey]);
            if($existing) {
                if(!hash_equals((string)$existing['payload_hash'],$payloadHash))throw new DomainException('Commerce return idempotency key was reused with a different payload.');
                $returnId=(int)$existing['id'];$pdo->commit();return ['return'=>$this->returnDetail($context,$returnId),'idempotent_replay'=>true];
            }
            $order=Database::one("SELECT id,status FROM industry_commerce_orders WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND industry_slug=? FOR UPDATE",[$orderId,$context->tenantId,$context->productId,$context->branchId,$definition['industry']]);
            if(!$order||!in_array((string)$order['status'],['fulfilled','partially_returned'],true))throw new DomainException('Only fulfilled commerce orders can be returned.');
            $returnId=Database::insert('INSERT INTO industry_commerce_returns(tenant_id,product_id,branch_id,industry_slug,order_id,code,idempotency_key,payload_hash,created_by) VALUES(?,?,?,?,?,?,?,?,?)',[$context->tenantId,$context->productId,$context->branchId,$definition['industry'],$orderId,$code,$idempotencyKey,$payloadHash,$context->userId]);
            foreach($normalized as $lineId=>$quantity) {
                $line=Database::one('SELECT id,inventory_item_id,quantity,returned_quantity FROM industry_commerce_order_lines WHERE id=? AND order_id=? AND tenant_id=? AND product_id=? AND branch_id=? FOR UPDATE',[$lineId,$orderId,$context->tenantId,$context->productId,$context->branchId]);
                if(!$line)throw new DomainException('Return line does not belong to the selected order.');
                $remaining=(float)$line['quantity']-(float)$line['returned_quantity'];
                if($quantity>$remaining+0.000001)throw new DomainException('Return quantity exceeds the unreturned fulfilled quantity.');
                Database::run('INSERT INTO industry_commerce_return_lines(return_id,tenant_id,product_id,branch_id,order_line_id,inventory_item_id,quantity) VALUES(?,?,?,?,?,?,?)',[$returnId,$context->tenantId,$context->productId,$context->branchId,$lineId,(int)$line['inventory_item_id'],number_format($quantity,3,'.','')]);
                (new InventoryService())->moveStock($context,(int)$line['inventory_item_id'],'return',number_format($quantity,3,'.',''),null,'Return '.$code.' for commerce order #'.$orderId,'industry_sale_return',$returnId,'commerce-return:'.$returnId.':'.$lineId);
                Database::run('UPDATE industry_commerce_order_lines SET returned_quantity=returned_quantity+? WHERE id=? AND order_id=? AND tenant_id=? AND product_id=? AND branch_id=?',[number_format($quantity,3,'.',''),$lineId,$orderId,$context->tenantId,$context->productId,$context->branchId]);
            }
            $remaining=(float)Database::scalar('SELECT COALESCE(SUM(quantity-returned_quantity),0) FROM industry_commerce_order_lines WHERE order_id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$orderId,$context->tenantId,$context->productId,$context->branchId]);
            $next=$remaining<=0.000001?'returned':'partially_returned';
            Database::run('UPDATE industry_commerce_orders SET status=?,updated_at=NOW() WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=?',[$next,$orderId,$context->tenantId,$context->productId,$context->branchId]);
            Database::run('INSERT INTO audit_events(tenant_id,actor_user_id,event_key,subject_type,subject_id,payload_json) VALUES(?,?,?,?,?,?)',[$context->tenantId,$context->userId,'industry.commerce.order.returned','industry_commerce_order',$orderId,json_encode(['product_id'=>$context->productId,'branch_id'=>$context->branchId,'return_id'=>$returnId,'return_code'=>$code,'status'=>$next],JSON_THROW_ON_ERROR)]);
            $pdo->commit();
            return ['return'=>$this->returnDetail($context,$returnId),'idempotent_replay'=>false];
        } catch(Throwable $error) {
            if($pdo->inTransaction())$pdo->rollBack();
            throw $error;
        }
    }

    public function detail(TenantContext $context,int $orderId): array
    {
        $definition=$this->definition($context);
        $this->authorize($context,$definition,'view');
        (new ModuleAccessService())->requirePermission($context,'inventory-ledger','inventory.view');
        $order=Database::one('SELECT id,industry_slug,code,status,warehouse_id,reservation_id,idempotency_key,created_by,created_at,updated_at FROM industry_commerce_orders WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND industry_slug=?',[$orderId,$context->tenantId,$context->productId,$context->branchId,$definition['industry']]);
        if(!$order)throw new DomainException('Commerce order not found in the selected scope.');
        $order['lines']=Database::all('SELECT id,record_id,inventory_item_id,sku_snapshot,item_name_snapshot,unit_price_snapshot,quantity,returned_quantity FROM industry_commerce_order_lines WHERE order_id=? AND tenant_id=? AND product_id=? AND branch_id=? ORDER BY id',[$orderId,$context->tenantId,$context->productId,$context->branchId]);
        $order['returns']=Database::all('SELECT id,code,created_at FROM industry_commerce_returns WHERE order_id=? AND tenant_id=? AND product_id=? AND branch_id=? ORDER BY id',[$orderId,$context->tenantId,$context->productId,$context->branchId]);
        return $order;
    }

    private function returnDetail(TenantContext $context,int $returnId): array
    {
        $definition=$this->definition($context);
        $return=Database::one('SELECT id,order_id,code,idempotency_key,created_at FROM industry_commerce_returns WHERE id=? AND tenant_id=? AND product_id=? AND branch_id=? AND industry_slug=?',[$returnId,$context->tenantId,$context->productId,$context->branchId,$definition['industry']]);
        if(!$return)throw new DomainException('Commerce return not found in the selected scope.');
        $return['lines']=Database::all('SELECT order_line_id,inventory_item_id,quantity FROM industry_commerce_return_lines WHERE return_id=? AND tenant_id=? AND product_id=? AND branch_id=? ORDER BY id',[$returnId,$context->tenantId,$context->productId,$context->branchId]);
        return $return;
    }

    private function definition(TenantContext $context): array
    {
        if($context->productId<1)throw new DomainException('Product context is required.');
        (new ProductAccessService())->assertOperational($context);
        $industry=(string)Database::scalar('SELECT i.slug FROM saas_products p JOIN industries i ON i.id=p.industry_id WHERE p.id=?',[$context->productId]);
        if(!isset(self::INDUSTRIES[$industry]))throw new DomainException('Inventory-backed commerce orders are supported only for apparel and pet-shop.');
        return ['industry'=>$industry]+self::INDUSTRIES[$industry];
    }

    private function authorize(TenantContext $context,array $definition,string $action): void
    {
        (new ModuleAccessService())->requirePermission($context,$definition['module'],'industry.'.$definition['industry'].'.'.$action);
    }
}
